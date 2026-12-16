<?php

namespace Tests\Unit\Domains\RepoContext;

use App\Domains\RepoContext\RepoSnapshotBuilder;
use PHPUnit\Framework\TestCase;

/**
 * What a repository snapshot keeps and leaves out (ADR 0052).
 */
final class RepoSnapshotBuilderTest extends TestCase
{
    public function test_keep_drops_dependencies_build_output_and_secrets(): void
    {
        $kept = RepoSnapshotBuilder::keep([
            'src/App.php', 'vendor/x/y.php', 'frontend/node_modules/a/b.js', 'dist/app.js', '.env', 'backend/.env.production',
            'deploy/server.pem', 'config/secrets.yaml', 'db/app.sqlite', 'README.md', '',
        ]);

        $this->assertSame(['README.md', 'src/App.php'], $kept);
    }

    public function test_modules_count_files_per_folder_up_to_three_levels(): void
    {
        $modules = RepoSnapshotBuilder::modules(['a/b/c/d/e.php', 'a/b/f.php', 'a/g.php', 'root.md']);

        $this->assertSame([
            ['path' => 'a', 'files' => 3],
            ['path' => 'a/b', 'files' => 2],
            ['path' => 'a/b/c', 'files' => 1],
        ], $modules);
    }

    public function test_doc_paths_are_ranked_and_limited_to_the_allowlist(): void
    {
        $docs = RepoSnapshotBuilder::docPaths(['README.md', 'docs/STAND.md', 'docs/FEATURES.md', 'backend/CLAUDE.md', 'src/CLAUDE.md/x.md', 'docs/other.md', 'a/b/CLAUDE.md']);

        $this->assertSame(['docs/FEATURES.md', 'docs/STAND.md', 'README.md', 'backend/CLAUDE.md'], $docs);
    }

    public function test_feature_paths_are_one_file_per_feature_without_the_readme(): void
    {
        $found = RepoSnapshotBuilder::featurePaths(['docs/features/README.md', 'docs/features/mail.md', 'docs/features/export.md', 'docs/features/deep/x.md', 'docs/features/notes.txt', 'docs/FEATURES.md']);

        $this->assertSame(['docs/features/mail.md', 'docs/features/export.md'], $found);
    }

    public function test_adr_titles_come_from_file_names(): void
    {
        $adrs = RepoSnapshotBuilder::adrs(['docs/adr/0043-skills-over-mcp.md', 'docs/adr/0002-api-spa-sanctum.md', 'docs/adr/README.md', 'docs/other/0001-x.md']);

        $this->assertSame([
            ['path' => 'docs/adr/0002-api-spa-sanctum.md', 'number' => 2, 'title' => 'api spa sanctum'],
            ['path' => 'docs/adr/0043-skills-over-mcp.md', 'number' => 43, 'title' => 'skills over mcp'],
        ], $adrs);
    }

    public function test_text_with_a_key_or_token_is_not_safe(): void
    {
        $this->assertTrue(RepoSnapshotBuilder::safeText("# Features\nLogin with a token header."));
        $this->assertFalse(RepoSnapshotBuilder::safeText("-----BEGIN RSA PRIVATE KEY-----\nabc"));
        $this->assertFalse(RepoSnapshotBuilder::safeText('token ghp_'.str_repeat('a', 36)));
        $this->assertFalse(RepoSnapshotBuilder::safeText("bad \xB1\xB1 bytes"));
    }
}
