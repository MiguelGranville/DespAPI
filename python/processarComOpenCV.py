import cv2
import numpy as np
import sys


def extrair_canal_limpo(img_bgr: np.ndarray) -> np.ndarray:
    if len(img_bgr.shape) == 3:
        b, g, r = cv2.split(img_bgr)
        if np.mean(np.abs(r.astype(np.int16) - g.astype(np.int16))) > 8:
            return r
        return cv2.cvtColor(img_bgr, cv2.COLOR_BGR2GRAY)
    return img_bgr


def corrigir_orientacao_90(gray: np.ndarray) -> np.ndarray:
    _, bin_inv = cv2.threshold(gray, 0, 255, cv2.THRESH_BINARY_INV + cv2.THRESH_OTSU)
    var_h = np.var(np.mean(bin_inv, axis=1))
    var_v = np.var(np.mean(bin_inv, axis=0))

    if var_v > var_h * 1.15:
        return cv2.rotate(gray, cv2.ROTATE_90_CLOCKWISE)

    return gray


def remover_fundo_e_sombras(gray: np.ndarray) -> np.ndarray:
    """
    Estima o fundo em uma versão 4x menor e redimensiona de volta.
    Mesmo resultado visual, mas ~50x mais rápido.
    """
    h, w = gray.shape
    pequena = cv2.resize(gray, (max(1, w // 4), max(1, h // 4)), interpolation=cv2.INTER_AREA)
    kernel_fundo = cv2.getStructuringElement(cv2.MORPH_ELLIPSE, (11, 11))
    fundo_pequeno = cv2.morphologyEx(pequena, cv2.MORPH_CLOSE, kernel_fundo)
    fundo = cv2.resize(fundo_pequeno, (w, h), interpolation=cv2.INTER_LINEAR)
    fundo = np.maximum(fundo, 1)
    return cv2.divide(gray, fundo, scale=255)


def remover_pontos_isolados(img_bin: np.ndarray, area_minima: int = 10) -> np.ndarray:
    """
    Versão 100% vetorizada com lookup table em NumPy (sem loop Python).
    """
    inv = cv2.bitwise_not(img_bin)
    num_labels, labels, stats, _ = cv2.connectedComponentsWithStats(inv, connectivity=8)

    areas = stats[:, cv2.CC_STAT_AREA]
    lut = np.zeros(num_labels, dtype=np.uint8)
    lut[1:] = (areas[1:] >= area_minima).astype(np.uint8) * 255

    limpa = lut[labels]
    return cv2.bitwise_not(limpa)


def preprocessar_dut(caminho_entrada: str, caminho_saida: str, binarizar: bool = True):
    img = cv2.imread(caminho_entrada, cv2.IMREAD_COLOR)
    if img is None:
        raise ValueError("Não foi possível carregar a imagem.")

    # 1. Canal mais limpo
    gray = extrair_canal_limpo(img)

    # 2. Upscaling controlado (evita estourar para 4000px+)
    h, w = gray.shape
    maior_lado = max(h, w)
    if maior_lado < 2200:
        escala = min(2.0, 2400.0 / maior_lado)
        gray = cv2.resize(gray, None, fx=escala, fy=escala, interpolation=cv2.INTER_CUBIC)

    # 3. Corrige orientação se estiver deitado
    gray = corrigir_orientacao_90(gray)

    # 4. Suavização leve e rápida
    gray = cv2.GaussianBlur(gray, (3, 3), 0)

    # 5. Remoção rápida de fundo e sombras
    gray = remover_fundo_e_sombras(gray)

    if not binarizar:
        cv2.imwrite(caminho_saida, gray)
        return

    # 6. Binarização adaptativa
    binaria = cv2.adaptiveThreshold(
        gray,
        255,
        cv2.ADAPTIVE_THRESH_GAUSSIAN_C,
        cv2.THRESH_BINARY,
        41,
        18
    )

    # 7. Remoção instantânea de pontos pretos isolados
    limpa = remover_pontos_isolados(binaria, area_minima=10)

    cv2.imwrite(caminho_saida, limpa)


if __name__ == "__main__":
    if len(sys.argv) < 3:
        print("Uso: python processarComOpenCV.py <entrada> <saida>")
        sys.exit(1)

    preprocessar_dut(sys.argv[1], sys.argv[2], binarizar=True)