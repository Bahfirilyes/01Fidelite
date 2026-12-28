<?php

namespace Tests\Unit;

use App\Support\Bidi;
use PHPUnit\Framework\TestCase;

class BidiTest extends TestCase
{
    public function test_les_nombres_restent_entiers_en_arabe(): void
    {
        $this->assertSame("هدية عند 20\u{00A0}000 دج، لديك 3/10 طوابع و50%", Bidi::numbers('هدية عند 20 000 دج، لديك 3 / 10 طوابع و50 %'));
        $this->assertSame('3 / 10 tampons', Bidi::auto('3 / 10 tampons')); // texte français : inchangé
        $this->assertSame('بطاقتك: 3/10', Bidi::auto('بطاقتك: 3 / 10'));
    }
}
