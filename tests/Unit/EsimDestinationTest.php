<?php

namespace Tests\Unit;

use App\Support\EsimDestination;
use PHPUnit\Framework\TestCase;

class EsimDestinationTest extends TestCase
{
    public function test_multi_code_list_becomes_a_region_label(): void
    {
        $raw = 'NO,DE,BE,FI,PT,BG,DK,LT,LU,LV,HR,UA,FR,HU,SE,SI,SK,GB,IE,EE,CH,MT,IS,IT,GR,ES,AT,CY,CZ,PL,RO,LI,NL,TR';
        $d = EsimDestination::describe($raw);

        $this->assertSame($raw, $d['value']);          // value stays raw so the filter still matches
        $this->assertSame('Europe 34+ areas', $d['label']);
        $this->assertNull($d['flag']);
    }

    public function test_asian_list_is_labelled_asia(): void
    {
        $d = EsimDestination::describe('JP,KR,CN,SG,TH');

        $this->assertSame('Asia 5+ areas', $d['label']);
    }

    public function test_mixed_continents_fall_back_to_global(): void
    {
        $d = EsimDestination::describe('US,GB,JP,NG');

        $this->assertSame('Global 4+ areas', $d['label']);
    }

    public function test_single_iso_code_becomes_a_country_name_with_flag(): void
    {
        $d = EsimDestination::describe('BE');

        $this->assertSame('Belgium', $d['label']);
        $this->assertSame('https://flagcdn.com/w40/be.png', $d['flag']);
    }

    public function test_single_full_name_keeps_its_name_and_flag(): void
    {
        $d = EsimDestination::describe('Nigeria');

        $this->assertSame('Nigeria', $d['label']);
        $this->assertSame('https://flagcdn.com/w40/ng.png', $d['flag']);
    }

    public function test_region_name_stays_as_is_without_a_flag(): void
    {
        $d = EsimDestination::describe('Europe');

        $this->assertSame('Europe', $d['label']);
        $this->assertNull($d['flag']);
    }
}
