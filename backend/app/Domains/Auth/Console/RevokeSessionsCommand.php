<?php

namespace App\Domains\Auth\Console;

use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Emergency brake: signs the owner out everywhere by deleting all sessions and rotating the remember token.
 */
final class RevokeSessionsCommand extends Command
{
    protected $signature = 'auth:revoke-sessions {email : E-mail address of the account}';

    protected $description = 'Noodrem: beëindig alle sessies van een account';

    public function handle(AuditLog $audit): int
    {
        $user = User::query()->select(['id', 'email'])->where('email', Str::lower((string) $this->argument('email')))->first();
        if ($user === null) {
            $this->error('Account niet gevonden.');

            return self::FAILURE;
        }

        $deleted = DB::table('sessions')->where('user_id', $user->id)->delete();
        $user->forceFill(['remember_token' => null])->save();
        $audit->record('auth.sessions_revoked', $user->id, ['sessions' => $deleted, 'via' => 'cli']);

        $this->info("{$deleted} sessie(s) beëindigd.");

        return self::SUCCESS;
    }
}
