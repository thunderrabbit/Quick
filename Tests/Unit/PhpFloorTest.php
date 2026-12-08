<?php

declare(strict_types=1);

namespace Tests\Unit;

use Codeception\Test\Unit;

class PhpFloorTest extends Unit
{
    public function testTheFloorItselfIsAccepted(): void
    {
        $this->assertTrue(\Version\Php::meetsFloor(80600));
    }

    public function testALaterVersionIsAccepted(): void
    {
        $this->assertTrue(\Version\Php::meetsFloor(80700));
    }

    public function testTheVersionJustBelowTheFloorIsRefused(): void
    {
        $this->assertFalse(\Version\Php::meetsFloor(80599));
    }

    public function testAnOlderMinorIsRefused(): void
    {
        $this->assertFalse(\Version\Php::meetsFloor(80500));
    }
}
