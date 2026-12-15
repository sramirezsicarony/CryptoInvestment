<?php

namespace Tests\Feature;

use Tests\TestCase;

class DashboardPageTest extends TestCase
{
    public function test_the_single_page_is_served(): void
    {
        $this->withoutVite();

        $this->get('/')
            ->assertOk()
            ->assertSee('CryptoInvestment')
            ->assertSee('name="display-timezone" content="America/Bogota"', escape: false)
            ->assertSee('id="history-chart"', escape: false);
    }
}
