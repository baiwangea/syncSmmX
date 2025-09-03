<?php

declare(strict_types=1);

namespace SyncSmm\Tests;

use PHPUnit\Framework\TestCase;
use SyncSmm\Config\Config;

class ConfigTest extends TestCase
{
    protected function setUp(): void
    {
        $_ENV = [];
        Config::load(__DIR__ . '/../');
    }

    public function testConfigLoad(): void
    {
        $this->assertIsArray(Config::all());
        $this->assertNotEmpty(Config::all());
    }

    public function testConfigGet(): void
    {
        $this->assertEquals('SyncSMM', Config::get('app.name'));
        $this->assertEquals('testing', Config::get('app.env'));
        $this->assertNull(Config::get('non.existent.key'));
        $this->assertEquals('default', Config::get('non.existent.key', 'default'));
    }

    public function testNestedConfig(): void
    {
        $this->assertIsArray(Config::get('app'));
        $this->assertEquals(':memory:', Config::get('database.path'));
    }
}