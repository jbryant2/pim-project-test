<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Service\SlugGenerator;
use PHPUnit\Framework\TestCase;

class SlugGeneratorTest extends TestCase
{
    private SlugGenerator $generator;

    protected function setUp(): void
    {
        $this->generator = new SlugGenerator();
    }

    /** @dataProvider slugProvider */
    public function testGenerate(string $input, string $expected): void
    {
        $this->assertSame($expected, $this->generator->generate($input));
    }

    public static function slugProvider(): array
    {
        return [
            'simple lowercase'       => ['hello world', 'hello-world'],
            'leading/trailing spaces'=> ['  Trim Me  ', 'trim-me'],
            'multiple spaces'        => ['Too   Many   Spaces', 'too-many-spaces'],
            'accented characters'    => ['Ünïcödé Tëxt', 'unicode-text'],
            'special characters'     => ['Price: $9.99!', 'price-9-99'],
            'already slug'           => ['already-a-slug', 'already-a-slug'],
            'mixed case'             => ['MiXeD CaSe', 'mixed-case'],
            'numbers'                => ['Product 42 XL', 'product-42-xl'],
            'hyphens preserved'      => ['pre-existing-slug', 'pre-existing-slug'],
        ];
    }
}
