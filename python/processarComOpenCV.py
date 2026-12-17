"""
ia gen
meu odio ao python não me permitiu programar nessa linguagem
mas ainda não esta bom suficiente
"""
#odio_ao_python

"""
Pré-processador de imagens de documentos para Tesseract OCR
Otimizado para imagens de BAIXO CONTRASTE e BAIXO CONSUMO DE RAM.

Pipeline:
  recorte manual -> limite de resolução -> perspectiva
  -> cinza de alto contraste (PCA em Lab leve) -> denoising adaptativo
  -> upscale inteligente -> normalização de iluminação + realce local
  -> esticamento robusto -> auto-recorte -> deskew -> CLAHE + nitidez
  -> binarização (Wolf-Jolion / Sauvola / Adaptativa / Otsu)
  -> limpeza de ruído -> margem branca
"""

import argparse
import gc
import sys
from pathlib import Path

import cv2
import numpy as np


# ============================================================
# CONFIGURAÇÕES
# ============================================================

MAX_DIMENSION = 3200         # limite seguro para manter RAM baixa
TARGET_DIMENSION = 2600      # maior lado desejado (~300 DPI para Tesseract)
MAX_UPSCALE = 2.5

CLAHE_CLIP_LIMIT = 3.0       # mais agressivo para puxar texto apagado
CLAHE_TILE_PX = 160

SHARPEN_AMOUNT = 1.2
SHARPEN_SIGMA = 1.0

ADAPTIVE_C = 12              # reduzido de 25 -> 12 para não apagar texto fraco
SAUVOLA_K = 0.18
WOLF_K = 0.25                # ideal para baixo contraste (0.15 a 0.35)

AUTO_CROP_FUSAO = 0.025
AUTO_CROP_MIN_AREA = 0.15

MARGEM_PX = 20
MAX_DESKEW = 10.0


def _impar(n):
    n = int(n)
    return n if n % 2 == 1 else n + 1


# ============================================================
# LEITURA E ESCRITA
# ============================================================

def carregar_imagem(caminho):
    """Carrega imagens inclusive em caminhos com caracteres especiais."""
    dados = np.fromfile(str(caminho), dtype=np.uint8)
    imagem = cv2.imdecode(dados, cv2.IMREAD_COLOR)

    if imagem is None:
        raise ValueError(f"Não foi possível carregar a imagem: {caminho}")

    return imagem


def salvar_imagem(caminho, imagem):
    """Salva a imagem verificando se a operação foi bem-sucedida."""
    caminho = Path(caminho)
    caminho.parent.mkdir(parents=True, exist_ok=True)

    extensao = caminho.suffix.lower()
    if not extensao:
        extensao = ".png"
        caminho = caminho.with_suffix(extensao)

    sucesso, buffer = cv2.imencode(extensao, imagem)
    if not sucesso:
        raise IOError(f"Não foi possível codificar a imagem: {caminho}")

    buffer.tofile(str(caminho))

    if not caminho.exists() or caminho.stat().st_size == 0:
        raise IOError(f"A imagem não foi salva corretamente: {caminho}")


def limitar_resolucao_inicial(imagem):
    """Evita explosão de RAM em fotos de 12MP-48MP antes de qualquer filtro."""
    h, w = imagem.shape[:2]
    maior = max(h, w)
    if maior > MAX_DIMENSION:
        escala = MAX_DIMENSION / maior
        return cv2.resize(imagem, None, fx=escala, fy=escala,
                          interpolation=cv2.INTER_AREA)
    return imagem


# ============================================================
# CORREÇÃO DE PERSPECTIVA
# ============================================================

def ordenar_pontos(pontos):
    """Ordena: sup-esq, sup-dir, inf-dir, inf-esq."""
    pontos = np.asarray(pontos, dtype=np.float32)

    soma = pontos.sum(axis=1)
    diferenca = np.diff(pontos, axis=1).flatten()

    return np.array([
        pontos[np.argmin(soma)],
        pontos[np.argmin(diferenca)],
        pontos[np.argmax(soma)],
        pontos[np.argmax(diferenca)],
    ], dtype=np.float32)


def detectar_documento(gray):
    """Localiza o documento; retorna None se não houver quadrilátero confiável."""
    altura, largura = gray.shape
    escala = min(1.0, 1200.0 / max(altura, largura))

    pequeno = (cv2.resize(gray, None, fx=escala, fy=escala,
                          interpolation=cv2.INTER_AREA)
               if escala < 1.0 else gray.copy())

    h, w = pequeno.shape
    area_imagem = h * w

    suavizada = cv2.GaussianBlur(pequeno, (5, 5), 0)
    bordas = cv2.Canny(suavizada, 30, 100)  # limiar mais sensível p/ baixo contraste

    kernel = cv2.getStructuringElement(cv2.MORPH_RECT, (5, 5))
    bordas = cv2.morphologyEx(bordas, cv2.MORPH_CLOSE, kernel, iterations=2)

    contornos, _ = cv2.findContours(bordas, cv2.RETR_LIST,
                                    cv2.CHAIN_APPROX_SIMPLE)
    contornos = sorted(contornos, key=cv2.contourArea, reverse=True)

    for contorno in contornos[:25]:
        area = cv2.contourArea(contorno)

        if area < area_imagem * 0.20 or area > area_imagem * 0.995:
            continue

        perimetro = cv2.arcLength(contorno, True)
        aproximacao = cv2.approxPolyDP(contorno, 0.02 * perimetro, True)

        if len(aproximacao) != 4 or not cv2.isContourConvex(aproximacao):
            continue

        pontos = ordenar_pontos(aproximacao.reshape(4, 2).astype(np.float32))

        largura_media = np.mean([np.linalg.norm(pontos[1] - pontos[0]),
                                 np.linalg.norm(pontos[2] - pontos[3])])
        altura_media = np.mean([np.linalg.norm(pontos[3] - pontos[0]),
                                np.linalg.norm(pontos[2] - pontos[1])])

        if min(largura_media, altura_media) < 50:
            continue
        if largura_media / altura_media > 4 or altura_media / largura_media > 4:
            continue

        return pontos / escala

    return None


def corrigir_perspectiva(imagem, pontos):
    """Aplica a transformação de perspectiva."""
    pontos = ordenar_pontos(pontos)
    tl, tr, br, bl = pontos

    largura = int(max(np.linalg.norm(br - bl), np.linalg.norm(tr - tl)))
    altura = int(max(np.linalg.norm(tr - br), np.linalg.norm(tl - bl)))
    largura, altura = max(1, largura), max(1, altura)

    if max(largura, altura) > MAX_DIMENSION:
        escala = MAX_DIMENSION / max(largura, altura)
        largura, altura = int(largura * escala), int(altura * escala)

    destino = np.array([[0, 0], [largura - 1, 0],
                        [largura - 1, altura - 1], [0, altura - 1]],
                       dtype=np.float32)

    matriz = cv2.getPerspectiveTransform(pontos, destino)

    return cv2.warpPerspective(imagem, matriz, (largura, altura),
                               flags=cv2.INTER_CUBIC,
                               borderMode=cv2.BORDER_REPLICATE)


# ============================================================
# ESCALA DE CINZA DE ALTO CONTRASTE (BAIXA RAM)
# ============================================================

def extrair_cinza(imagem):
    """Cinza padrão (luminância)."""
    return cv2.cvtColor(imagem, cv2.COLOR_BGR2GRAY)


def cinza_alto_contraste(imagem):
    """
    Calcula o eixo de maior contraste em Lab (PCA) usando uma versão
    reduzida da imagem (economia massiva de RAM) e projeta os canais
    originais diretamente sem alocar múltiplos arrays float32 grandes.
    """
    h, w = imagem.shape[:2]
    escala = min(1.0, 900.0 / max(h, w))

    pequena = (cv2.resize(imagem, None, fx=escala, fy=escala,
                          interpolation=cv2.INTER_AREA)
               if escala < 1.0 else imagem)

    lab_p = cv2.cvtColor(pequena, cv2.COLOR_BGR2LAB).astype(np.float32)
    ph, pw = lab_p.shape[:2]

    sigma = max(8.0, min(ph, pw) / 35.0)
    passa_alta = lab_p - cv2.GaussianBlur(lab_p, (0, 0), sigma)
    amostra = passa_alta.reshape(-1, 3)

    usar_pca = amostra.std(axis=0).max() >= 1.0
    if usar_pca:
        covariancia = np.cov(amostra.T)
        _, vetores = np.linalg.eigh(covariancia)
        eixo = vetores[:, -1].astype(np.float32)
        media = lab_p.reshape(-1, 3).mean(axis=0).astype(np.float32)

    del lab_p, passa_alta, amostra

    # Converte a imagem principal para Lab em uint8 (metade da RAM de float32)
    lab = cv2.cvtColor(imagem, cv2.COLOR_BGR2LAB)

    if not usar_pca:
        gray = lab[:, :, 0].astype(np.float32)
    else:
        # Projeção canal a canal economiza memória
        gray = (lab[:, :, 0].astype(np.float32) - media[0]) * eixo[0]
        gray += (lab[:, :, 1].astype(np.float32) - media[1]) * eixo[1]
        gray += (lab[:, :, 2].astype(np.float32) - media[2]) * eixo[2]

    del lab

    lo, hi = np.percentile(gray, (0.5, 99.5))
    if hi - lo < 1e-3:
        return extrair_cinza(imagem)

    gray -= lo
    gray *= (255.0 / (hi - lo))
    np.clip(gray, 0, 255, out=gray)

    # Garante fundo claro e texto escuro
    if float(np.mean(gray)) > float(np.median(gray)):
        gray = 255.0 - gray

    return gray.astype(np.uint8)


# ============================================================
# REDIMENSIONAMENTO
# ============================================================

def redimensionar_inteligente(gray):
    """Amplia imagens pequenas e reduz as excessivamente grandes."""
    altura, largura = gray.shape
    maior_lado = max(altura, largura)

    if maior_lado > MAX_DIMENSION:
        escala = MAX_DIMENSION / maior_lado
    elif maior_lado < TARGET_DIMENSION:
        escala = min(MAX_UPSCALE, TARGET_DIMENSION / maior_lado)
    else:
        escala = 1.0

    if abs(escala - 1.0) < 1e-3:
        return gray

    interpolacao = cv2.INTER_CUBIC if escala > 1 else cv2.INTER_AREA
    return cv2.resize(gray, None, fx=escala, fy=escala,
                      interpolation=interpolacao)


# ============================================================
# ILUMINAÇÃO E CONTRASTE EXTREMO
# ============================================================

def normalizar_iluminacao(gray):
    """
    Remove sombras e gradientes dividindo pelo fundo estimado por
    fechamento morfológico, e reforça traços apagados via diferença local.
    """
    altura, largura = gray.shape
    fator = 4

    pequeno = cv2.resize(gray, (max(1, largura // fator),
                                max(1, altura // fator)),
                         interpolation=cv2.INTER_AREA)

    k = _impar(max(7, min(altura, largura) // 160))
    elemento = cv2.getStructuringElement(cv2.MORPH_ELLIPSE, (k, k))

    fundo = cv2.morphologyEx(pequeno, cv2.MORPH_CLOSE, elemento)
    fundo = cv2.medianBlur(fundo, _impar(max(5, k // 2)))
    fundo = cv2.GaussianBlur(fundo, (0, 0), max(2, k / 3))

    fundo = cv2.resize(fundo, (largura, altura),
                       interpolation=cv2.INTER_LINEAR)
    fundo = np.maximum(fundo, 1)

    # Divisão normaliza a iluminação global
    dividida = cv2.divide(gray, fundo, scale=255)

    # Reforço de contraste para texto muito fraco:
    # onde gray < fundo (texto), amplifica a diferença proporcionalmente
    diff = cv2.subtract(fundo, gray)
    if np.percentile(diff, 99) < 40:  # indício forte de baixo contraste
        ganho = min(3.0, 60.0 / max(float(np.percentile(diff, 99)), 5.0))
        reforcada = cv2.subtract(dividida,
                                 np.clip(diff.astype(np.float32) * (ganho - 1.0),
                                         0, 255).astype(np.uint8))
        return reforcada

    return dividida


def esticar_contraste(gray):
    """
    Estica o histograma de forma robusta a bordas pretas:
    usa percentis 1% (texto) e 75% (fundo) para maximizar a separação.
    """
    lo = np.percentile(gray, 1.0)
    hi = np.percentile(gray, 75.0)

    if hi - lo < 6:
        return gray

    esticada = (gray.astype(np.float32) - lo) * (255.0 / (hi - lo))
    np.clip(esticada, 0, 255, out=esticada)
    return esticada.astype(np.uint8)


# ============================================================
# DESKEW
# ============================================================

def estimar_angulo(gray):
    """Estima a inclinação do texto por perfil de projeção horizontal."""
    altura, largura = gray.shape
    escala = min(1.0, 900.0 / max(altura, largura))

    pequeno = (cv2.resize(gray, None, fx=escala, fy=escala,
                          interpolation=cv2.INTER_AREA)
               if escala < 1.0 else gray)

    _, binaria = cv2.threshold(pequeno, 0, 255,
                               cv2.THRESH_BINARY_INV + cv2.THRESH_OTSU)

    ph, pw = binaria.shape
    centro = (pw / 2, ph / 2)

    def pontuar(angulo):
        matriz = cv2.getRotationMatrix2D(centro, angulo, 1.0)
        rotacionada = cv2.warpAffine(binaria, matriz, (pw, ph),
                                     flags=cv2.INTER_NEAREST)
        perfil = rotacionada.sum(axis=1, dtype=np.float64)
        return np.sum(np.diff(perfil) ** 2)

    grosseiros = np.arange(-MAX_DESKEW, MAX_DESKEW + 0.01, 1.0)
    melhor = max(grosseiros, key=pontuar)

    finos = np.arange(melhor - 1.0, melhor + 1.01, 0.1)
    return float(max(finos, key=pontuar))


def corrigir_inclinacao(gray):
    angulo = estimar_angulo(gray)

    if abs(angulo) < 0.15:
        return gray, 0.0

    altura, largura = gray.shape
    matriz = cv2.getRotationMatrix2D((largura / 2, altura / 2), angulo, 1.0)

    rotacionada = cv2.warpAffine(gray, matriz, (largura, altura),
                                 flags=cv2.INTER_CUBIC,
                                 borderMode=cv2.BORDER_CONSTANT,
                                 borderValue=255)
    return rotacionada, angulo


# ============================================================
# RUÍDO, CLAHE E NITIDEZ
# ============================================================

def estimar_ruido(gray):
    """Estimativa de sigma do ruído (método de Immerkaer - corrigido)."""
    h, w = gray.shape
    kernel = np.array([[1, -2, 1], [-2, 4, -2], [1, -2, 1]], dtype=np.float32)
    conv = cv2.filter2D(gray.astype(np.float32), -1, kernel)
    return float(np.sqrt(np.pi / 2.0) / (6.0 * (w - 2) * (h - 2))
                 * np.sum(np.abs(conv)))


def reduzir_ruido(gray):
    """
    Denoising leve e econômico em RAM:
    usa filtro bilateral (preserva bordas de letras fracas) em ruído baixo/médio
    e fastNlMeans controlado apenas quando o ruído é alto.
    """
    sigma = estimar_ruido(gray)
    if sigma < 4.0:
        return cv2.bilateralFilter(gray, d=5, sigmaColor=25, sigmaSpace=25)

    forca = float(np.clip(sigma * 0.75, 4, 18))
    return cv2.fastNlMeansDenoising(gray, None, h=forca,
                                    templateWindowSize=7,
                                    searchWindowSize=15)


def melhorar_contraste(gray):
    """CLAHE com grade proporcional ao tamanho da imagem."""
    altura, largura = gray.shape
    grade = (int(np.clip(largura // CLAHE_TILE_PX, 4, 16)),
             int(np.clip(altura // CLAHE_TILE_PX, 4, 16)))

    clahe = cv2.createCLAHE(clipLimit=CLAHE_CLIP_LIMIT, tileGridSize=grade)
    return clahe.apply(gray)


def melhorar_nitidez(gray):
    """Unsharp masking (realça bordas sem engordar ruído)."""
    desfocada = cv2.GaussianBlur(gray, (0, 0), sigmaX=SHARPEN_SIGMA)
    nitida = cv2.addWeighted(gray, 1.0 + SHARPEN_AMOUNT,
                             desfocada, -SHARPEN_AMOUNT, 0)
    return np.clip(nitida, 0, 255).astype(np.uint8)


# ============================================================
# BINARIZAÇÃO (FOCO EM BAIXO CONTRASTE)
# ============================================================

def tamanho_janela(gray):
    """Janela local proporcional à imagem (cobre alguns caracteres)."""
    menor = min(gray.shape)
    return _impar(np.clip(menor // 30, 31, 101))


def binarizar_wolf(gray):
    """
    Wolf-Jolion: padrão-ouro para documentos de BAIXO CONTRASTE.
    Normaliza o limiar pelo mínimo global (M) e pelo desvio padrão
    máximo local (R), recuperando texto apagado que Otsu e Adaptativo
    comum apagam completamente.
    """
    janela = tamanho_janela(gray)
    g = gray.astype(np.float32)

    media = cv2.boxFilter(g, -1, (janela, janela), normalize=True,
                          borderType=cv2.BORDER_REPLICATE)
    media2 = cv2.boxFilter(g * g, -1, (janela, janela), normalize=True,
                           borderType=cv2.BORDER_REPLICATE)
    desvio = np.sqrt(np.maximum(media2 - media * media, 0.0))
    del media2

    M = float(np.percentile(g, 1.0))  # robusto contra pixels mortos
    R = max(float(np.max(desvio)), 1.0)

    limiar = (1.0 - WOLF_K) * media + WOLF_K * M + WOLF_K * (desvio / R) * (media - M)
    resultado = np.where(g > limiar, 255, 0).astype(np.uint8)
    return resultado


def binarizar_sauvola(gray):
    """Sauvola com R dinâmico (melhor que R=128 fixo para baixo contraste)."""
    janela = tamanho_janela(gray)
    g = gray.astype(np.float32)

    media = cv2.boxFilter(g, -1, (janela, janela), normalize=True,
                          borderType=cv2.BORDER_REPLICATE)
    media2 = cv2.boxFilter(g * g, -1, (janela, janela), normalize=True,
                           borderType=cv2.BORDER_REPLICATE)
    desvio = np.sqrt(np.maximum(media2 - media * media, 0.0))
    del media2

    R = max(float(np.percentile(desvio, 99.5)), 32.0)
    limiar = media * (1.0 + SAUVOLA_K * (desvio / R - 1.0))
    return np.where(g > limiar, 255, 0).astype(np.uint8)


def binarizar_adaptativa(gray):
    """Threshold adaptativo gaussiano calibrado para baixo contraste."""
    return cv2.adaptiveThreshold(gray, 255,
                                 cv2.ADAPTIVE_THRESH_GAUSSIAN_C,
                                 cv2.THRESH_BINARY,
                                 tamanho_janela(gray),
                                 ADAPTIVE_C)


def binarizar_otsu(gray):
    """Limiarização global automática."""
    _, resultado = cv2.threshold(gray, 0, 255,
                                 cv2.THRESH_BINARY + cv2.THRESH_OTSU)
    return resultado


def remover_manchas(binaria):
    """
    Limpeza da imagem binária sem destruir letras finas:
    - remove pontos pretos isolados minúsculos;
    - remove manchas grandes coladas na borda (sombra do papel).
    """
    altura, largura = binaria.shape
    area_minima = max(3, int(altura * largura / 1_800_000))

    invertida = 255 - binaria
    total, rotulos, stats, _ = cv2.connectedComponentsWithStats(
        invertida, connectivity=8)

    x = stats[1:, cv2.CC_STAT_LEFT]
    y = stats[1:, cv2.CC_STAT_TOP]
    w = stats[1:, cv2.CC_STAT_WIDTH]
    h = stats[1:, cv2.CC_STAT_HEIGHT]
    area = stats[1:, cv2.CC_STAT_AREA]

    pequeno = area < area_minima

    margem = 2
    toca_borda = ((x <= margem) | (y <= margem) |
                  (x + w >= largura - margem) | (y + h >= altura - margem))
    grande = (h > 0.15 * altura) | (w > 0.15 * largura)

    remover = np.zeros(total, dtype=bool)
    remover[1:] = pequeno | (toca_borda & grande)

    resultado = binaria.copy()
    resultado[remover[rotulos]] = 255
    return resultado


def adicionar_margem(imagem):
    return cv2.copyMakeBorder(imagem, MARGEM_PX, MARGEM_PX, MARGEM_PX,
                              MARGEM_PX, cv2.BORDER_CONSTANT, value=255)


def gerar_versao(cinza_final, nome):
    """Gera uma única versão sob demanda para economizar RAM."""
    if nome == "cinza":
        return adicionar_margem(cinza_final)
    if nome == "wolf":
        return adicionar_margem(remover_manchas(binarizar_wolf(cinza_final)))
    if nome == "sauvola":
        return adicionar_margem(remover_manchas(binarizar_sauvola(cinza_final)))
    if nome == "adaptativa":
        return adicionar_margem(remover_manchas(binarizar_adaptativa(cinza_final)))
    if nome == "otsu":
        return adicionar_margem(remover_manchas(binarizar_otsu(cinza_final)))
    raise ValueError(f"Modo inválido: {nome}")


# ============================================================
# RECORTE E LIMPEZA DE CANETA
# ============================================================

def interpretar_recorte(texto, largura, altura):
    try:
        x1, y1, x2, y2 = [float(v) for v in texto.split(",")]
    except ValueError:
        raise ValueError("Recorte inválido. Use: x1,y1,x2,y2")

    if max(x1, y1, x2, y2) <= 1.0:
        x1, x2 = x1 * largura, x2 * largura
        y1, y2 = y1 * altura, y2 * altura

    x1, x2 = sorted((int(round(x1)), int(round(x2))))
    y1, y2 = sorted((int(round(y1)), int(round(y2))))

    x1, y1 = max(0, x1), max(0, y1)
    x2, y2 = min(largura, x2), min(altura, y2)

    if x2 - x1 < 50 or y2 - y1 < 50:
        raise ValueError("Recorte muito pequeno ou fora da imagem.")

    return x1, y1, x2, y2


def recortar_manual(imagem, texto):
    altura, largura = imagem.shape[:2]
    x1, y1, x2, y2 = interpretar_recorte(texto, largura, altura)
    return imagem[y1:y2, x1:x2]


def recorte_automatico(gray):
    altura, largura = gray.shape
    escala = min(1.0, 800.0 / max(altura, largura))

    pequeno = (cv2.resize(gray, None, fx=escala, fy=escala,
                          interpolation=cv2.INTER_AREA)
               if escala < 1.0 else gray)

    _, binaria = cv2.threshold(pequeno, 0, 255,
                               cv2.THRESH_BINARY_INV + cv2.THRESH_OTSU)

    ph, pw = binaria.shape

    total, rotulos, stats, _ = cv2.connectedComponentsWithStats(binaria, 8)
    pontos = np.zeros(total, dtype=bool)
    pontos[1:] = stats[1:, cv2.CC_STAT_AREA] < 6
    binaria[pontos[rotulos]] = 0

    k = _impar(max(9, int(min(ph, pw) * AUTO_CROP_FUSAO)))
    fundida = cv2.dilate(binaria, np.ones((k, k), np.uint8))

    total, rotulos, stats, _ = cv2.connectedComponentsWithStats(fundida, 8)
    if total <= 1:
        return gray, None

    tinta = np.bincount(rotulos.ravel(),
                        weights=(binaria > 0).ravel(),
                        minlength=total)[1:]
    idx = int(np.argmax(tinta)) + 1

    x, y, w, h = (int(stats[idx, c]) for c in
                  (cv2.CC_STAT_LEFT, cv2.CC_STAT_TOP,
                   cv2.CC_STAT_WIDTH, cv2.CC_STAT_HEIGHT))

    if w * h < AUTO_CROP_MIN_AREA * pw * ph:
        return gray, None

    folga = k // 2
    x1 = max(0, int((x - folga) / escala))
    y1 = max(0, int((y - folga) / escala))
    x2 = min(largura, int((x + w + folga) / escala))
    y2 = min(altura, int((y + h + folga) / escala))

    return gray[y1:y2, x1:x2], (x1, y1, x2, y2)


def mascara_caneta_azul(imagem):
    hsv = cv2.cvtColor(imagem, cv2.COLOR_BGR2HSV)
    h, s, v = cv2.split(hsv)

    mascara = ((h >= 95) & (h <= 150) & (s >= 70) & (v >= 40))
    mascara = mascara.astype(np.uint8) * 255

    mascara = cv2.morphologyEx(mascara, cv2.MORPH_OPEN,
                               np.ones((2, 2), np.uint8))
    return cv2.dilate(mascara, np.ones((3, 3), np.uint8))


# ============================================================
# AVALIAÇÃO COM TESSERACT (OPCIONAL)
# ============================================================

_AVISOS = set()


def escolher_idioma(pytesseract, lang):
    try:
        instalados = set(pytesseract.get_languages(config=""))
    except Exception:
        return lang

    pedidos = [x for x in lang.split("+") if x]
    ok = [x for x in pedidos if x in instalados]

    if len(ok) != len(pedidos) and lang not in _AVISOS:
        _AVISOS.add(lang)
        faltando = ", ".join(x for x in pedidos if x not in instalados)
        print(f"[AVISO] Idioma(s) do Tesseract não instalado(s): {faltando}.")

    if ok:
        return "+".join(ok)
    return "eng" if "eng" in instalados else lang


def avaliar_ocr(imagem, lang, psm):
    try:
        import pytesseract
    except ImportError:
        return None

    lang = escolher_idioma(pytesseract, lang)
    config = f"--oem 1 --psm {psm}"
    dados = pytesseract.image_to_data(imagem, lang=lang, config=config,
                                      output_type=pytesseract.Output.DICT)

    confiancas = []
    for texto, conf in zip(dados["text"], dados["conf"]):
        try:
            conf = float(conf)
        except ValueError:
            continue
        if texto.strip() and conf >= 0:
            confiancas.append(conf)

    media = float(np.mean(confiancas)) if confiancas else 0.0
    texto = pytesseract.image_to_string(imagem, lang=lang, config=config)
    return media, len(confiancas), texto


# ============================================================
# PIPELINE PRINCIPAL
# ============================================================

MODOS_DISPONIVEIS = ("wolf", "sauvola", "adaptativa", "otsu", "cinza")


def preprocessar_dut(caminho_entrada, caminho_saida, modo="wolf",
                     variantes=False, perspectiva=True, deskew=True,
                     recorte=None, auto_recorte=False, remover_azul=False,
                     ocr=False, lang="por", psm=6):

    imagem = carregar_imagem(caminho_entrada)
    print(f"[1/10] Imagem carregada ({imagem.shape[1]}x{imagem.shape[0]}).")

    # 1. Recorte manual
    if recorte:
        imagem = recortar_manual(imagem, recorte)
        print(f"[2/10] Recorte manual: {imagem.shape[1]}x{imagem.shape[0]}")
    else:
        print("[2/10] Recorte manual não solicitado.")

    # Limita resolução cedo para manter RAM baixa
    imagem = limitar_resolucao_inicial(imagem)

    # 2. Perspectiva
    if perspectiva:
        pontos = detectar_documento(extrair_cinza(imagem))
        if pontos is not None:
            try:
                imagem = corrigir_perspectiva(imagem, pontos)
                print("[3/10] Perspectiva corrigida.")
            except cv2.error as erro:
                print(f"[AVISO] Correção de perspectiva ignorada: {erro}")
        else:
            print("[3/10] Documento não identificado. Mantendo original.")
    else:
        print("[3/10] Correção de perspectiva desativada.")

    # 3. Cinza de alto contraste (+ remoção opcional de caneta azul)
    gray = cinza_alto_contraste(imagem)

    if remover_azul:
        mascara = mascara_caneta_azul(imagem)
        gray[mascara > 0] = 255
        print(f"[4/10] Cinza aplicado; caneta azul removida "
              f"({100.0 * np.count_nonzero(mascara) / mascara.size:.1f}%).")
        del mascara
    else:
        print("[4/10] Cinza de alto contraste aplicado.")

    # Libera a imagem colorida original da RAM imediatamente
    del imagem
    gc.collect()

    # 4. Denoising
    gray = reduzir_ruido(gray)
    print("[5/10] Ruído reduzido.")

    # 5. Resolução
    gray = redimensionar_inteligente(gray)
    print(f"[6/10] Resolução ajustada: {gray.shape[1]}x{gray.shape[0]}")

    # 6. Iluminação + realce de baixo contraste + esticamento
    gray = normalizar_iluminacao(gray)
    gray = esticar_contraste(gray)

    # 7. Recorte automático
    if auto_recorte:
        gray, caixa = recorte_automatico(gray)
        if caixa:
            print(f"[7/10] Recorte automático: {gray.shape[1]}x"
                  f"{gray.shape[0]} (caixa {caixa}).")
        else:
            print("[7/10] Recorte automático sem confiança; mantido inteiro.")
    else:
        print("[7/10] Recorte automático desativado.")

    # 8. Deskew
    if deskew:
        gray, angulo = corrigir_inclinacao(gray)
        print(f"[8/10] Inclinação corrigida: {angulo:+.1f}°")
    else:
        print("[8/10] Correção de inclinação desativada.")

    # 9. CLAHE + nitidez
    gray = melhorar_contraste(gray)
    cinza_final = melhorar_nitidez(gray)
    del gray
    print("[9/10] CLAHE e nitidez aplicados.")

    # 10. Binarização sob demanda (baixa RAM)
    if modo == "auto":
        pontuacoes = {}
        for nome in MODOS_DISPONIVEIS:
            img_teste = gerar_versao(cinza_final, nome)
            resultado = avaliar_ocr(img_teste, lang, psm)
            del img_teste
            if resultado is None:
                raise RuntimeError(
                    "O modo 'auto' precisa de pytesseract "
                    "(pip install pytesseract) e do Tesseract instalado."
                )
            conf, palavras, _ = resultado
            pontuacoes[nome] = conf * np.log1p(palavras)
            print(f"   {nome:<11} conf={conf:5.1f}  palavras={palavras}")

        modo = max(pontuacoes, key=pontuacoes.get)
        print(f"[AUTO] Melhor modo: {modo}")

    if modo not in MODOS_DISPONIVEIS:
        raise ValueError(
            f"Modo inválido. Use: {', '.join(MODOS_DISPONIVEIS)} ou auto."
        )

    imagem_final = gerar_versao(cinza_final, modo)
    print(f"[10/10] Binarização ({modo}) concluída.")

    salvar_imagem(caminho_saida, imagem_final)
    print(f"\n[OK] Resultado salvo: {caminho_saida}")

    if variantes:
        caminho = Path(caminho_saida)
        for nome in MODOS_DISPONIVEIS:
            if nome == modo:
                continue
            img_var = gerar_versao(cinza_final, nome)
            destino = caminho.with_name(
                f"{caminho.stem}_{nome}{caminho.suffix}")
            salvar_imagem(destino, img_var)
            del img_var
            print(f"[OK] Variante salva: {destino}")

    if ocr:
        resultado = avaliar_ocr(imagem_final, lang, psm)
        if resultado is None:
            print("[AVISO] pytesseract não instalado; OCR ignorado.")
        else:
            conf, palavras, texto = resultado
            print(f"\n[OCR] confiança média: {conf:.1f}% | "
                  f"palavras: {palavras}\n")
            print(texto)

    return True


# ============================================================
# EXECUÇÃO
# ============================================================

def main():
    parser = argparse.ArgumentParser(
        description="Pré-processador de documentos para Tesseract OCR "
                    "(otimizado para baixo contraste e baixa RAM).")

    parser.add_argument("entrada", help="Caminho da imagem original.")
    parser.add_argument("saida", help="Caminho da imagem processada.")

    parser.add_argument(
        "--modo",
        choices=list(MODOS_DISPONIVEIS) + ["auto"],
        default="wolf",
        help="Imagem de saída. Padrão: 'wolf' (melhor para baixo contraste). "
             "'auto' testa todas com o Tesseract.")

    parser.add_argument("--variantes", action="store_true",
                        help="Salva também as versões alternativas.")
    parser.add_argument("--recortar", metavar="X1,Y1,X2,Y2",
                        help="Recorta a foto original antes de tudo.")
    parser.add_argument("--auto-recorte", action="store_true",
                        help="Isola automaticamente o bloco principal de texto.")
    parser.add_argument("--remover-azul", action="store_true",
                        help="Apaga traços de caneta azul/violeta.")
    parser.add_argument("--sem-perspectiva", action="store_true",
                        help="Desativa a correção de perspectiva.")
    parser.add_argument("--sem-deskew", action="store_true",
                        help="Desativa a correção de inclinação.")
    parser.add_argument("--ocr", action="store_true",
                        help="Executa o Tesseract no resultado e imprime o texto.")
    parser.add_argument("--lang", default="por",
                        help="Idioma do Tesseract (padrão: por).")
    parser.add_argument("--psm", type=int, default=6,
                        help="Page segmentation mode do Tesseract (padrão: 6).")

    args = parser.parse_args()

    try:
        preprocessar_dut(
            caminho_entrada=args.entrada,
            caminho_saida=args.saida,
            modo=args.modo,
            variantes=args.variantes,
            perspectiva=not args.sem_perspectiva,
            deskew=not args.sem_deskew,
            recorte=args.recortar,
            auto_recorte=args.auto_recorte,
            remover_azul=args.remover_azul,
            ocr=args.ocr,
            lang=args.lang,
            psm=args.psm,
        )
    except Exception as erro:
        print(f"[ERRO] {type(erro).__name__}: {erro}", file=sys.stderr)
        sys.exit(1)


if __name__ == "__main__":
    main()