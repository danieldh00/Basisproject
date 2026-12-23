<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A failed update puts back the previous image, not the database (ADR 0005). So a migration that removes, renames or
 * changes something must say in its docblock why the previous image keeps working: a line "Rollback: ...".
 */
final class MigrationRollbackTest extends TestCase
{
    /** Older migrations ran before this rule and are never changed. */
    private const int RULE_SINCE = 57;

    private const string BREAKING = '/(->|::)(drop\w*|rename\w*)\(|->change\(|->set\w*Nullable\(|\b(DROP|RENAME)\s+(TABLE|COLUMN|CONSTRAINT|TO)\b|\bSET\s+NOT\s+NULL\b|\bADD\s+CONSTRAINT\b/i';

    public function test_a_migration_that_takes_something_away_explains_the_rollback(): void
    {
        $unexplained = [];
        foreach (glob(dirname(__DIR__, 2).'/database/migrations/*.php') ?: [] as $file) {
            if ((int) substr(basename($file), 0, 4) >= self::RULE_SINCE && ! self::allowed((string) file_get_contents($file))) {
                $unexplained[] = basename($file);
            }
        }
        $this->assertSame([], $unexplained, 'Takes something away in up(): add a line "Rollback: ..." to its docblock, or split it (skill /nieuwe-migratie).');
    }

    /**
     * @return iterable<string, array{0: string, 1: string, 2: bool}>
     */
    public static function migrations(): iterable
    {
        yield 'new column' => ['', '$table->string("a")->nullable();', true];
        yield 'dropped column' => ['', '$table->dropColumn("a");', false];
        yield 'dropped table' => ['', 'Schema::dropIfExists("a");', false];
        yield 'renamed table' => ['', 'Schema::rename("a", "b");', false];
        yield 'changed column' => ['', '$table->string("a", 10)->change();', false];
        yield 'raw sql' => ['', 'DB::statement("ALTER TABLE a DROP COLUMN b");', false];
        yield 'explained' => ['Rollback: the previous image does not read this column any more.', '$table->dropColumn("a");', true];
    }

    #[DataProvider('migrations')]
    public function test_what_counts_as_taking_away(string $note, string $up, bool $allowed): void
    {
        $source = "/**\n * Text.\n * {$note}\n */\npublic function up(): void\n{\n    {$up}\n}\n\npublic function down(): void\n{\n    Schema::drop('x');\n}\n";

        $this->assertSame($allowed, self::allowed($source));
    }

    private static function allowed(string $source): bool
    {
        $up = strstr(substr($source, (int) strpos($source, 'function up(')), 'function down(', true);

        return preg_match(self::BREAKING, $up === false ? $source : $up) !== 1 || preg_match('/^\s*\*\s*Rollback:\s*\S+/m', $source) === 1;
    }
}
