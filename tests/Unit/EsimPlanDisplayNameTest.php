<?php

namespace Tests\Unit;

use App\Models\EsimPlan;
use PHPUnit\Framework\TestCase;

class EsimPlanDisplayNameTest extends TestCase
{
    private function plan(array $attrs): EsimPlan
    {
        return new EsimPlan($attrs);
    }

    public function test_regional_plan_shows_region_and_area_count(): void
    {
        $plan = $this->plan([
            'country_name' => 'NO,DE,BE,FI,PT,BG,DK,LT,LU,LV,HR,UA,FR,HU,SE,SI,SK,GB,IE,EE,CH,MT,IS,IT,GR,ES,AT,CY,CZ,PL,RO,LI,NL,TR',
            'region' => 'Europe',
            'name' => 'Europe (35 areas) 50GB 90Days',
        ]);

        // Area count is parsed from the plan name when present.
        $this->assertSame('Europe 35+ areas', $plan->displayName());
    }

    public function test_regional_plan_without_name_count_falls_back_to_code_count(): void
    {
        $plan = $this->plan([
            'country_name' => 'JP,KR,CN,SG,TH',
            'region' => 'Asia',
            'name' => 'Asia Regional 10GB',
        ]);

        $this->assertSame('Asia 5+ areas', $plan->displayName());
    }

    public function test_single_country_plan_shows_normalised_name(): void
    {
        $plan = $this->plan([
            'country_name' => 'US', 'country_code' => 'US', 'name' => 'United States 1GB 7 Days',
        ]);

        $this->assertSame('United States', $plan->displayName());
    }
}
