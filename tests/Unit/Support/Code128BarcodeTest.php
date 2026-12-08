<?php

namespace Tests\Unit\Support;

use App\Support\Code128Barcode;
use InvalidArgumentException;
use Tests\TestCase;

class Code128BarcodeTest extends TestCase
{
    public function test_renders_a_code128b_svg_with_a_valid_checksum_for_a_printable_sku(): void
    {
        $svg = (new Code128Barcode)->toSvg('AB');

        $this->assertStringContainsString('viewBox="0 0 77 64"', $svg);
        $this->assertStringContainsString('<title>Code 128 barcode for AB</title>', $svg);
        $this->assertStringContainsString('<rect x="43" y="2" width="4" height="60"/>', $svg);
    }

    public function test_rejects_skus_outside_code128b_printable_ascii(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new Code128Barcode)->toSvg('SKU-💖');
    }

    public function test_escapes_sku_metadata_in_the_generated_svg(): void
    {
        $svg = (new Code128Barcode)->toSvg('<SKU>');

        $this->assertStringContainsString('aria-label="Code 128 barcode for &lt;SKU&gt;"', $svg);
        $this->assertStringNotContainsString('<title>Code 128 barcode for <SKU></title>', $svg);
    }
}
