<?php

namespace App\Domains\Auth\Console;

use App\Domains\Audit\AuditLog;
use App\Domains\Mcp\OAuthGrants;
use App\Domains\Push\PushNotifier;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Emergency brake: signs the owner out everywhere by deleting all sessions and rotating the remember token,
 * and revokes the MCP connector tokens (ADR 0019) and push subscriptions.
 */
final class RevokeSessionsCommand extends Command
{
    protected $signature = 'auth:revoke-sessions {email : E-mail address of the account}';

    protected $description = 'Noodrem: beëindig alle sessies en koppelingen van een account';

    public function handle(AuditLog $audit, OAuthGrants $grants, PushNotifier $push): int
    {
        // Deleting rows only ends sessions with the database driver; anything else would report a false success.
        if (config('session.driver') !== 'database') {
            $this->error('Sessiedriver is niet "database"; sessies kunnen zo niet worden beëindigd.');

            return self::FAILURE;
        }

        $user = User::query()->select(['id', 'email'])->where('email', Str::lower((string) $this->argument('email')))->first();
        if ($user === null) {
            $this->error('Account niet gevonden.');

            return self::FAILURE;
        }

        $deleted = DB::table('sessions')->where('user_id', $user->id)->delete();
        // A new token instead of none: a sign-in that still waits for its code ends too (EndStaleSignIn).
        $user->forceFill(['remember_token' => Str::random(60)])->save();
        $tokens = $grants->revokeAll($user->id);
        $push->forget($user);
        $audit->record('auth.sessions_revoked', $user->id, ['sessions' => $deleted, 'oauth_tokens' => $tokens, 'via' => 'cli']);

        $this->info("{$deleted} sessie(s) beëindigd, {$tokens} koppeltoken(s) ingetrokken.");

        return self::SUCCESS;
    }
}
