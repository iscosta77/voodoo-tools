<?php

declare(strict_types=1);

namespace Iscos\VoodooTools;

use GdImage;
use RuntimeException;

/**
 * Image — ferramentas de imagem com GD (zero dependencias).
 *
 * - crop():       recorta com posicionamento livre (x, y, largura, altura)
 * - toWebp():     converte e compacta para WebP
 * - watermark():  insere uma logo (PNG com transparencia) como marca d'agua
 *
 * Herdeira das ferramentas de reuso que Ildefonso Costa criava para os
 * proprios projetos — agora de volta, para quem ainda programa na unha.
 */
final class Image
{
    private const POSICOES = ['top-left', 'top-right', 'bottom-left', 'bottom-right', 'center'];

    /**
     * Recorta uma imagem com posicionamento livre.
     *
     * @param string $src     caminho da imagem original (jpeg/png/gif/webp)
     * @param string $dest    caminho de saida (extensao define o formato)
     * @param int    $x       posicao X do recorte (px, da esquerda)
     * @param int    $y       posicao Y do recorte (px, do topo)
     * @param int    $w       largura do recorte (px)
     * @param int    $h       altura do recorte (px)
     * @param int    $quality qualidade (1-100) para jpeg/webp
     */
    public static function crop(string $src, string $dest, int $x, int $y, int $w, int $h, int $quality = 85): bool
    {
        self::assertGd();
        $im = self::carregar($src);

        $x = max(0, $x);
        $y = max(0, $y);
        $w = min($w, imagesx($im) - $x);
        $h = min($h, imagesy($im) - $y);
        if ($w <= 0 || $h <= 0) {
            imagedestroy($im);
            throw new RuntimeException('Recorte fora dos limites da imagem.');
        }

        $cortada = imagecrop($im, ['x' => $x, 'y' => $y, 'width' => $w, 'height' => $h]);
        imagedestroy($im);
        if ($cortada === false) {
            throw new RuntimeException('Falha ao recortar a imagem.');
        }

        return self::salvar($cortada, $dest, $quality);
    }

    /**
     * Converte (e compacta) uma imagem para WebP.
     *
     * @param int $quality 0-100 (padrao 85 — bom equilibrio tamanho/qualidade)
     */
    public static function toWebp(string $src, string $dest, int $quality = 85): bool
    {
        self::assertGd();
        $im = self::carregar($src);

        $ok = imagewebp($im, $dest, self::qualidade($quality));
        imagedestroy($im);
        if (!$ok) {
            throw new RuntimeException('Falha ao converter para WebP.');
        }

        return true;
    }

    /**
     * Insere uma logo como marca d'agua.
     *
     * @param string $logo     caminho do PNG da logo (com transparencia)
     * @param string $position top-left | top-right | bottom-left | bottom-right | center
     * @param int    $margin   margem das bordas (px)
     * @param int    $opacity  opacidade da logo 0-100 (padrao 80)
     */
    public static function watermark(
        string $src,
        string $dest,
        string $logo,
        string $position = 'bottom-right',
        int $margin = 10,
        int $opacity = 80,
        int $quality = 85,
    ): bool {
        self::assertGd();
        if (!in_array($position, self::POSICOES, true)) {
            throw new RuntimeException("Posicao invalida: {$position} (use " . implode(', ', self::POSICOES) . ').');
        }

        $im = self::carregar($src);
        $logoIm = self::carregar($logo, true);

        $lw = imagesx($logoIm);
        $lh = imagesy($logoIm);
        $iw = imagesx($im);
        $ih = imagesy($im);

        $lx = match ($position) {
            'top-left' => $margin,
            'top-right' => $iw - $lw - $margin,
            'bottom-left' => $margin,
            'bottom-right' => $iw - $lw - $margin,
            'center' => (int) (($iw - $lw) / 2),
        };
        $ly = match ($position) {
            'top-left', 'top-right' => $margin,
            'bottom-left', 'bottom-right' => $ih - $lh - $margin,
            'center' => (int) (($ih - $lh) / 2),
        };
        $lx = max(0, $lx);
        $ly = max(0, $ly);

        // aplica opacidade na logo (PNG alpha preservada)
        imagecopymerge($im, $logoIm, $lx, $ly, 0, 0, $lw, $lh, self::qualidade($opacity));
        imagedestroy($logoIm);

        $ok = self::salvar($im, $dest, $quality);
        imagedestroy($im);

        return $ok;
    }

    /**
     * Gera um thumbnail com cache por dimensao.
     *
     * Padrao popularizado pelo CoffeeCode Cropper (que Ildefonso usava):
     * make($imagem, 400) ou make($imagem, 400, 400) — cobre, corta no centro
     * e salva em cache/ com nome baseado nas dimensoes. Segunda chamada
     * com os mesmos parametros = cache hit, sem reprocessar.
     *
     * @return string caminho do arquivo gerado (use numa tag <img>)
     */
    public static function thumb(string $src, int $w, int $h = null, string $cacheDir = 'cache', int $quality = 75): string
    {
        self::assertGd();
        $info = @getimagesize($src);
        if ($info === false) {
            throw new RuntimeException("Arquivo de imagem invalido: {$src}");
        }
        [$iw, $ih] = $info;
        $w = max(1, $w);
        $h = $h === null ? (int) round($ih * $w / $iw) : max(1, $h);

        $cacheDir = rtrim($cacheDir, '/\\');

        // anti path traversal: cacheDir deve ser uma pasta simples (sem ..)
        if ($cacheDir === '' || str_contains($cacheDir, '..')) {
            throw new \InvalidArgumentException('cacheDir invalido (nao pode conter "..").');
        }

        $hash = md5((string) realpath($src) . (string) filesize($src) . "{$w}x{$h}x{$quality}");
        $nome = pathinfo($src, PATHINFO_FILENAME) . "-{$w}x{$h}-{$hash}.jpg";
        $dest = "{$cacheDir}/{$nome}";

        // cache hit — nada a reprocessar
        if (is_file($dest)) {
            return $dest;
        }

        if (!is_dir($cacheDir) && !mkdir($cacheDir, 0755, true) && !is_dir($cacheDir)) {
            throw new RuntimeException("Nao foi possivel criar o cache: {$cacheDir}");
        }

        $im = self::carregar($src);

        // cover: redimensiona proporcionalmente cobrindo a area, corta no centro
        $ratio = max($w / $iw, $h / $ih);
        $nw = (int) round($iw * $ratio);
        $nh = (int) round($ih * $ratio);

        $thumb = imagecreatetruecolor($w, $h);
        $branco = imagecolorallocate($thumb, 255, 255, 255);
        imagefill($thumb, 0, 0, $branco); // fundo branco p/ jpeg
        imagecopyresampled(
            $thumb,
            $im,
            0,
            0,
            (int) (($nw - $w) / 2),
            (int) (($nh - $h) / 2),
            $w,
            $h,
            $nw,
            $nh,
        );

        $ok = imagejpeg($thumb, $dest, self::qualidade($quality));
        imagedestroy($im);
        imagedestroy($thumb);
        if (!$ok) {
            throw new RuntimeException("Falha ao gerar thumb: {$dest}");
        }

        return $dest;
    }

    /**
     * Carrega qualquer imagem suportada pelo GD.
     */
    private static function carregar(string $caminho, bool $preservarAlpha = false): GdImage
    {
        if (!is_file($caminho)) {
            throw new RuntimeException("Arquivo nao encontrado: {$caminho}");
        }

        $info = @getimagesize($caminho);
        if ($info === false) {
            throw new RuntimeException("Arquivo de imagem invalido: {$caminho}");
        }

        $im = match ($info[2]) {
            IMAGETYPE_JPEG => imagecreatefromjpeg($caminho),
            IMAGETYPE_PNG => imagecreatefrompng($caminho),
            IMAGETYPE_GIF => imagecreatefromgif($caminho),
            IMAGETYPE_WEBP => imagecreatefromwebp($caminho),
            default => throw new RuntimeException('Formato nao suportado (use JPEG, PNG, GIF ou WebP): ' . $info['mime']),
        };

        if ($im === false) {
            throw new RuntimeException("Falha ao abrir: {$caminho}");
        }

        if ($preservarAlpha) {
            imagealphablending($im, false);
            imagesavealpha($im, true);
        }

        return $im;
    }

    /**
     * Salva conforme a extensao do destino.
     */
    private static function salvar(GdImage $im, string $dest, int $quality): bool
    {
        $ext = strtolower(pathinfo($dest, PATHINFO_EXTENSION));

        $ok = match ($ext) {
            'webp' => imagewebp($im, $dest, self::qualidade($quality)),
            'png' => imagepng($im, $dest, (int) round((100 - $quality) / 10)),
            'gif' => imagegif($im, $dest),
            default => imagejpeg($im, $dest, self::qualidade($quality)),
        };

        if (!$ok) {
            throw new RuntimeException("Falha ao salvar: {$dest}");
        }

        return true;
    }

    private static function qualidade(int $q): int
    {
        return max(0, min(100, $q));
    }

    private static function assertGd(): void
    {
        if (!extension_loaded('gd') || !function_exists('imagecrop')) {
            throw new RuntimeException('A extensao GD do PHP e necessaria (habilite ext-gd).');
        }
    }
}
