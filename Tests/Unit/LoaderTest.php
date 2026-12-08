<?php

declare(strict_types=1);

namespace Tests\Unit;

use Codeception\Test\Unit;
use Config\EConfigInvalid;
use Config\Loader;

class LoaderTest extends Unit
{
    private string $root;

    protected function _before(): void
    {
        $this->root = sys_get_temp_dir() . '/loader-' . bin2hex(random_bytes(4));
        mkdir($this->root, 0700);
    }

    protected function _after(): void
    {
        array_map(unlink(...), glob($this->root . '/*') ?: []);
        rmdir($this->root);
    }

    private function siteConfig(string $php): void
    {
        file_put_contents($this->root . '/' . Loader::FILE, $php);
    }

    public function testReadsSiteConfigAndDerivesAppPath(): void
    {
        $this->siteConfig("<?php return [
            'dbHost' => 'h', 'dbName' => 'n', 'dbUser' => 'u', 'dbPass' => 'p',
            'post_path_journal' => '/j', 'storyFile' => '/s.txt',
            'display_errors' => true,
        ];");

        $settings = Loader::load($this->root);

        $this->assertSame($this->root, $settings->app_path);
        $this->assertSame('/j', $settings->post_path_journal);
        $this->assertTrue($settings->display_errors);
    }

    public function testRefusesASiteConfigThatIsNotAnArray(): void
    {
        $this->siteConfig('<?php $dbPass = "p";');

        $this->expectException(EConfigInvalid::class);
        $this->expectExceptionMessage('site_config.php must return an array');
        Loader::load($this->root);
    }

    public function testATypoNamesTheLineButNotTheCode(): void
    {
        $this->siteConfig("<?php return [\n'dbPass' => 'hunter2' 'dbUser' => 'u',\n];");

        try {
            Loader::load($this->root);
            $this->fail('A file that does not parse was accepted');
        } catch (EConfigInvalid $e) {
            $this->assertStringContainsString('does not parse, line 2', $e->getMessage());
            $this->assertStringNotContainsString('hunter2', $e->getMessage());
        }
    }

    public function testSaysWhatIsMissingWhenThereIsNoFile(): void
    {
        $this->expectException(EConfigInvalid::class);
        $this->expectExceptionMessage('No site_config.php in ' . $this->root);
        Loader::load($this->root);
    }

    public function testFallsBackToTheOldConfigFile(): void
    {
        // Declares the global \Config, so it can run once per process: this is that once.
        mkdir($this->root . '/classes', 0700);
        file_put_contents($this->root . '/' . Loader::LEGACY_FILE, '<?php
            class Config {
                public string $domain_name = "quick.example.com";
                public string $app_path = "/home/barefoot_rob/quick.robnugen.com";
                public string $post_path_journal = "/j";
                public string $storyFile = "/s.txt";
                public string $dbHost = "h";
                public string $dbUser = "u";
                public string $dbPass = "p";
                public string $dbName = "n";
            }');

        try {
            $settings = Loader::load($this->root);
        } finally {
            unlink($this->root . '/' . Loader::LEGACY_FILE);
            rmdir($this->root . '/classes');
        }

        $this->assertSame('/j', $settings->post_path_journal);
        $this->assertSame($this->root, $settings->app_path);
    }

    public function testLegacyConfigKeepsItsValuesAndLosesItsAppPath(): void
    {
        $legacy = new class {
            public string $domain_name = 'quick.example.com';
            public string $app_path = '/home/user/sibling.com';
            public string $post_path_journal = '/j';
            public string $storyFile = '/s.txt';
            public string $dbHost = 'h';
            public string $dbUser = 'u';
            public string $dbPass = 'p';
            public string $dbName = 'n';
            public bool $display_errors = true;
        };

        $settings = Loader::fromLegacy($legacy, '/home/user/quick.example.com');

        $this->assertSame('/home/user/quick.example.com', $settings->app_path);
        $this->assertSame('quick.example.com', $settings->domain_name);
        $this->assertSame('/s.txt', $settings->storyFile);
        $this->assertTrue($settings->display_errors);
    }

    public function testLegacyConfigWithoutNewerPropertiesGetsTheirDefaults(): void
    {
        // Older than display_errors, as a live Config.php may be.
        $legacy = new class {
            public string $post_path_journal = '/j';
            public string $storyFile = '/s.txt';
            public string $dbHost = 'h';
            public string $dbName = 'n';
            public string $dbUser = 'u';
            public string $dbPass = 'p';
        };

        $settings = Loader::fromLegacy($legacy, '/r');

        $this->assertFalse($settings->display_errors);
        $this->assertSame('', $settings->domain_name);
    }

    public function testLegacyConfigWithAnEmptyPasswordStopsTheSite(): void
    {
        // ConfigSample shipped dbPass = ''; a server that never set it fails closed.
        $legacy = new class {
            public string $post_path_journal = '/j';
            public string $storyFile = '/s.txt';
            public string $dbHost = 'h';
            public string $dbName = 'n';
            public string $dbUser = 'u';
            public string $dbPass = '';
        };

        $this->expectException(EConfigInvalid::class);
        $this->expectExceptionMessage("'dbPass' must not be empty");
        Loader::fromLegacy($legacy, '/r');
    }
}
