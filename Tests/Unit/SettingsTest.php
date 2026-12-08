<?php

declare(strict_types=1);

namespace Tests\Unit;

use Codeception\Test\Unit;
use Config\EConfigInvalid;
use Config\Settings;

class SettingsTest extends Unit
{
    /** @return array<string, mixed> */
    private function minimal(): array
    {
        return [
            'dbHost' => 'mysql.example.com',
            'dbName' => 'quick_db',
            'dbUser' => 'quick_user',
            'dbPass' => 'correct horse battery staple',
            'post_path_journal' => '/home/u/journal/content/journal',
            'storyFile' => '/home/u/x0x0x0/x0x0x0.txt',
        ];
    }

    public function testMinimalFileTakesTheShippedDefaults(): void
    {
        $settings = Settings::fromArray($this->minimal(), '/home/u/quick.example.com');

        $this->assertSame('/home/u/quick.example.com', $settings->app_path);
        $this->assertSame('/home/u/journal/content/journal', $settings->post_path_journal);
        $this->assertSame('/home/u/x0x0x0/x0x0x0.txt', $settings->storyFile);
        $this->assertSame('', $settings->domain_name);
        $this->assertFalse($settings->display_errors);
    }

    public function testGivenValuesReplaceTheDefaults(): void
    {
        $settings = Settings::fromArray(
            [
                'domain_name' => 'quick.example.com',
                'display_errors' => true,
            ] + $this->minimal(),
            '/home/u/quick.example.com',
        );

        $this->assertSame('quick.example.com', $settings->domain_name);
        $this->assertTrue($settings->display_errors);
    }

    public function testRefusesAMisspelledKey(): void
    {
        $this->expectException(EConfigInvalid::class);
        $this->expectExceptionMessage("unknown key: 'display_erors'");
        Settings::fromArray(['display_erors' => true] + $this->minimal(), '/r');
    }

    public function testRefusesAnAppPathFromTheFile(): void
    {
        $this->expectException(EConfigInvalid::class);
        $this->expectExceptionMessage("unknown key: 'app_path'");
        Settings::fromArray(['app_path' => '/home/u/sibling.com'] + $this->minimal(), '/r');
    }

    public function testRefusesAMissingRequiredKey(): void
    {
        $values = $this->minimal();
        unset($values['storyFile']);

        $this->expectException(EConfigInvalid::class);
        $this->expectExceptionMessage("'storyFile' is missing");
        Settings::fromArray($values, '/r');
    }

    public function testRefusesAnEmptyPassword(): void
    {
        $this->expectException(EConfigInvalid::class);
        $this->expectExceptionMessage("'dbPass' must not be empty");
        Settings::fromArray(['dbPass' => '  '] + $this->minimal(), '/r');
    }

    public function testRefusesAnEmptyJournalPath(): void
    {
        $this->expectException(EConfigInvalid::class);
        $this->expectExceptionMessage("'post_path_journal' must not be empty");
        Settings::fromArray(['post_path_journal' => ''] + $this->minimal(), '/r');
    }

    public function testRefusesAnEmptyAppPath(): void
    {
        $this->expectException(EConfigInvalid::class);
        $this->expectExceptionMessage("'app_path' must not be empty");
        Settings::fromArray($this->minimal(), '');
    }

    public function testRefusesAStringWhereABoolBelongs(): void
    {
        // 'false' is a non-empty string, so a loose check would read it as true.
        $this->expectException(EConfigInvalid::class);
        $this->expectExceptionMessage("'display_errors' must be true or false, not string");
        Settings::fromArray(['display_errors' => 'false'] + $this->minimal(), '/r');
    }

    public function testRefusesAnExplicitNullInsteadOfDefaultingIt(): void
    {
        // `??` reads a present null as absent, which handed back the default.
        $this->expectException(EConfigInvalid::class);
        $this->expectExceptionMessage("'display_errors' must be true or false, not null");
        Settings::fromArray(['display_errors' => null] + $this->minimal(), '/r');
    }

    public function testRefusesAnExplicitNullForAnOptionalString(): void
    {
        $this->expectException(EConfigInvalid::class);
        $this->expectExceptionMessage("'domain_name' must be a string, not null");
        Settings::fromArray(['domain_name' => null] + $this->minimal(), '/r');
    }

    public function testWrongTypeMessageLeavesTheValueOut(): void
    {
        try {
            Settings::fromArray(['dbPass' => 12345678] + $this->minimal(), '/r');
            $this->fail('An int password was accepted');
        } catch (EConfigInvalid $e) {
            $this->assertSame("Config 'dbPass' must be a string, not int", $e->getMessage());
        }
    }

    public function testCannotBeChangedOnceBuilt(): void
    {
        $settings = Settings::fromArray($this->minimal(), '/r');

        $this->expectException(\Error::class);
        $this->expectExceptionMessage('readonly');
        // @phpstan-ignore property.readOnlyAssignOutOfClass (the point of the test)
        $settings->display_errors = true;
    }

    public function testDumpHidesThePassword(): void
    {
        $dump = print_r(Settings::fromArray($this->minimal(), '/r'), true);

        $this->assertStringNotContainsString('correct horse', $dump);
        $this->assertStringContainsString('(hidden)', $dump);
        $this->assertStringContainsString('quick_user', $dump);
    }
}
