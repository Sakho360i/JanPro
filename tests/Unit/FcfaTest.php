<?php

namespace Tests\Unit;

use App\Support\Fcfa;
use PHPUnit\Framework\TestCase;

class FcfaTest extends TestCase
{
    public function test_formats_amounts_with_thin_spaces(): void
    {
        $this->assertSame("50\u{202F}000", Fcfa::format(50000));
        $this->assertSame("1\u{202F}250\u{202F}000", Fcfa::format(1250000));
        $this->assertSame('500', Fcfa::format(500));
    }

    public function test_short_format_in_millions(): void
    {
        $this->assertSame("11,4\u{00A0}M", Fcfa::short(11_400_000));
        $this->assertSame("2,1\u{00A0}M", Fcfa::short(2_100_000));
        $this->assertSame("16,1\u{00A0}M", Fcfa::short(16_050_000));
        $this->assertSame("75\u{202F}000", Fcfa::short(75_000));
    }
}
