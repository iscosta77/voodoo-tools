<?php

declare(strict_types=1);

namespace Iscos\VoodooTools\Tests;

use Iscos\VoodooTools\Image;
use PHPUnit\Framework\TestCase;

/**
 * Testes do modulo Image (GD real).
 */
final class ImageTest extends TestCase
{
    private string $dir;
    private string $foto;
    private string $logo;

    protected function setUp(): void
    {
        if (!extension_loaded('gd') || !function_exists('imagecrop')) {
            self::markTestSkipped('ext-gd necessario para os testes.');
        }

        $this->dir = sys_get_temp_dir() . '/voodoo-tools-test-' . bin2hex(random_bytes(4));
        mkdir($this->dir, 0777, true);

        // foto de teste: 200x150 com 4 quadrantes de cores diferentes
        $this->foto = $this->dir . '/foto.jpg';
        $im = imagecreatetruecolor(200, 150);
        imagefilledrectangle($im, 0, 0, 99, 74, imagecolorallocate($im, 255, 0, 0));     // vermelho
        imagefilledrectangle($im, 100, 0, 199, 74, imagecolorallocate($im, 0, 255, 0));   // verde
        imagefilledrectangle($im, 0, 75, 99, 149, imagecolorallocate($im, 0, 0, 255));    // azul
        imagefilledrectangle($im, 100, 75, 199, 149, imagecolorallocate($im, 255, 255, 0)); // amarelo
        imagejpeg($im, $this->foto, 90);
        imagedestroy($im);

        // logo de teste: 40x30 PNG com transparencia
        $this->logo = $this->dir . '/logo.png';
        $l = imagecreatetruecolor(40, 30);
        imagesavealpha($l, true);
        $transparente = imagecolorallocatealpha($l, 0, 0, 0, 127);
        imagefill($l, 0, 0, $transparente);
        imagefilledrectangle($l, 5, 5, 35, 25, imagecolorallocate($l, 0, 0, 0));
        imagepng($l, $this->logo);
        imagedestroy($l);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($this->dir);
    }

    public function testCropRecortaNaPosicao(): void
    {
        $dest = $this->dir . '/recorte.png';
        Image::crop($this->foto, $dest, 100, 75, 100, 75); // quadrante amarelo

        $this->assertFileExists($dest);
        [$w, $h] = getimagesize($dest);
        $this->assertSame([100, 75], [$w, $h]);
    }

    public function testCropForaDosLimitesRecortaAteABorda(): void
    {
        $dest = $this->dir . '/borda.png';
        Image::crop($this->foto, $dest, 190, 140, 100, 100); // sobra 10x10

        [$w, $h] = getimagesize($dest);
        $this->assertSame([10, 10], [$w, $h]);
    }

    public function testToWebpConverteECompacta(): void
    {
        $dest = $this->dir . '/foto.webp';
        Image::toWebp($this->foto, $dest, 80);

        $this->assertFileExists($dest);
        $this->assertSame('image/webp', mime_content_type($dest));
        $this->assertLessThan(filesize($this->foto), filesize($dest), 'webp deve ser menor que o jpeg');
    }

    public function testWatermarkMantemTamanhoEAdicionaLogo(): void
    {
        $dest = $this->dir . '/com-logo.jpg';
        Image::watermark($this->foto, $dest, $this->logo, 'bottom-right', 10, 100);

        $this->assertFileExists($dest);
        [$w, $h] = getimagesize($dest);
        [$ow, $oh] = getimagesize($this->foto);
        $this->assertSame([$ow, $oh], [$w, $h]);
    }

    public function testWatermarkCentro(): void
    {
        $dest = $this->dir . '/centro.png';
        Image::watermark($this->foto, $dest, $this->logo, 'center', 0, 80);

        $this->assertFileExists($dest);
        [$w, $h] = getimagesize($dest);
        $this->assertSame(200, $w);
    }

    public function testPosicaoInvalidaLancaErro(): void
    {
        $this->expectException(\RuntimeException::class);
        Image::watermark($this->foto, $this->dir . '/x.jpg', $this->logo, 'meio-da-rua');
    }

    public function testArquivoInexistenteLancaErro(): void
    {
        $this->expectException(\RuntimeException::class);
        Image::crop($this->dir . '/nao-existe.jpg', $this->dir . '/x.jpg', 0, 0, 10, 10);
    }

    public function testFormatoInvalidoLancaErro(): void
    {
        $txt = $this->dir . '/fake.jpg';
        file_put_contents($txt, 'isto nao e uma imagem');

        $this->expectException(\RuntimeException::class);
        Image::toWebp($txt, $this->dir . '/x.webp');
    }

    public function testThumbComLarguraSo(): void
    {
        $cache = $this->dir . '/cache';
        $dest = Image::thumb($this->foto, 100, null, $cache);

        $this->assertFileExists($dest);
        [$w, $h] = getimagesize($dest);
        $this->assertSame(100, $w);
        $this->assertSame(75, $h); // 200x150 -> 100x75 (proporcao mantida)
    }

    public function testThumbQuadradoComCache(): void
    {
        $cache = $this->dir . '/cache';
        $dest1 = Image::thumb($this->foto, 80, 80, $cache);
        $dest2 = Image::thumb($this->foto, 80, 80, $cache);

        [$w, $h] = getimagesize($dest1);
        $this->assertSame([80, 80], [$w, $h]);
        $this->assertSame($dest1, $dest2, 'segunda chamada deve bater no cache');
        $this->assertSame(1, count(glob($cache . '/*') ?: []), 'apenas um arquivo no cache');
    }

    public function testThumbOutrasDimensoesCriamNovoArquivo(): void
    {
        $cache = $this->dir . '/cache';
        $dest1 = Image::thumb($this->foto, 80, 80, $cache);
        $dest2 = Image::thumb($this->foto, 40, 40, $cache);

        $this->assertNotSame($dest1, $dest2);
        $this->assertSame(2, count(glob($cache . '/*') ?: []));
    }
}
