<?php

namespace Tests\Unit\Domains\Github;

use App\Domains\Github\GithubVersionFile;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Reading the version from a manifest file (ADR 0022, aanvulling 2026-12-09): only a top-level version number counts.
 */
final class GithubVersionFileTest extends TestCase
{
    /**
     * @return array<string, array{0: string, 1: string, 2: string|null}>
     */
    public static function manifests(): array
    {
        return [
            'json' => ['package.json', '{"name": "x", "version": "1.54.5"}', '1.54.5'],
            'json placeholder' => ['package.json', '{"version": "0.0.0"}', null],
            'json without version' => ['package.json', '{"name": "x"}', null],
            'json invalid' => ['package.json', '{', null],
            'json absurdly long number' => ['package.json', '{"version": "1.'.str_repeat('9', 300).'"}', null],
            'yaml quoted' => ['config.yaml', "name: Lijstjes\nversion: \"0.9.4\"\nslug: x\n", '0.9.4'],
            'yaml with v and comment' => ['config.yaml', "version: v2.3.1 # release\n", '2.3.1'],
            'yaml indented only' => ['config.yaml', "image:\n  version: 1.2.3\n", null],
            'yaml no number' => ['config.yaml', "version: latest\n", null],
            'toml project' => ['pyproject.toml', "[tool.bumpversion]\nversion = \"9.9.9\"\n\n[project]\nname = \"x\"\nversion = \"1.2.3\"\n", '1.2.3'],
            'toml poetry' => ['pyproject.toml', "[tool.poetry]\nversion = '0.4.0-beta.1'\n", '0.4.0-beta.1'],
            'toml other table only' => ['pyproject.toml', "[tool.bumpversion]\nversion = \"9.9.9\"\n", null],
        ];
    }

    #[DataProvider('manifests')]
    public function test_parse(string $file, string $text, ?string $expected): void
    {
        $this->assertSame($expected, GithubVersionFile::parse($file, $text));
    }
}
