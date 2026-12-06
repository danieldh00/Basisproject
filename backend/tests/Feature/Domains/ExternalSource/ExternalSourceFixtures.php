<?php

namespace Tests\Feature\Domains\ExternalSource;

use App\Domains\ExternalSource\ExternalSource;
use App\Models\User;
use Illuminate\Support\Facades\Http;

/**
 * Shared set-up: two fake sources with their own secrets folders, so every test also proves isolation.
 */
trait ExternalSourceFixtures
{
    protected string $secretsDir;

    protected FakeAdminApi $books;

    protected FakeAdminApi $notes;

    protected function setUpSources(): void
    {
        $this->secretsDir = sys_get_temp_dir().'/external-sources-'.bin2hex(random_bytes(4));
        config(['services.external_sources.secrets_dir' => $this->secretsDir]);
        Http::preventStrayRequests();

        $this->books = (new FakeAdminApi('https://boeken.example', 'boeken-token-0123456789abcdef0123', [
            [
                'name' => 'books', 'label' => 'Boeken', 'writable' => true, 'creatable' => true, 'deletable' => true, 'titleField' => 'title', 'count' => 0,
                'fields' => [
                    ['name' => 'title', 'label' => 'Titel', 'type' => 'text', 'required' => true, 'editable' => true, 'maxLength' => 80],
                    ['name' => 'notes', 'label' => 'Notities', 'type' => 'textarea', 'editable' => true],
                    ['name' => 'pages', 'label' => "Pagina's", 'type' => 'integer', 'editable' => true, 'min' => 1, 'max' => 5000],
                    ['name' => 'status', 'label' => 'Status', 'type' => 'enum', 'editable' => true, 'options' => [['value' => 'wish', 'label' => 'Wens'], ['value' => 'read', 'label' => 'Gelezen']]],
                    ['name' => 'finished', 'label' => 'Uit', 'type' => 'boolean', 'editable' => true],
                    ['name' => 'extra', 'label' => 'Extra', 'type' => 'json', 'editable' => true],
                    ['name' => 'score', 'label' => 'Score', 'type' => 'stars', 'editable' => true],
                    ['name' => 'readingTime', 'label' => 'Leestijd', 'type' => 'duration', 'editable' => false],
                ],
            ],
            [
                'name' => 'authors', 'label' => 'Auteurs', 'writable' => false, 'creatable' => true, 'titleField' => 'name',
                'fields' => [['name' => 'name', 'label' => 'Naam', 'type' => 'text', 'editable' => true]],
            ],
        ]))->register();

        $this->notes = (new FakeAdminApi('https://notities.example', 'notities-token-0123456789abcdef01', [
            ['name' => 'notes', 'label' => 'Notities', 'writable' => true, 'creatable' => true, 'deletable' => true, 'fields' => [
                ['name' => 'text', 'label' => 'Tekst', 'type' => 'textarea', 'editable' => true, 'required' => true],
            ]],
        ]))->register();
    }

    protected function tearDown(): void
    {
        if (isset($this->secretsDir) && is_dir($this->secretsDir)) {
            exec('rm -rf '.escapeshellarg($this->secretsDir));
        }
        parent::tearDown();
    }

    /** Writes the secrets folder of one source. */
    protected function secret(string $ref, string $token, ?string $accessId = null, ?string $accessSecret = null): void
    {
        $dir = $this->secretsDir.'/'.$ref;
        if (! is_dir($dir)) {
            mkdir($dir, 0700, true);
        }
        file_put_contents($dir.'/token', $token."\n");
        if ($accessId !== null && $accessSecret !== null) {
            file_put_contents($dir.'/cf_access_client_id', $accessId);
            file_put_contents($dir.'/cf_access_client_secret', $accessSecret);
        }
    }

    protected function source(FakeAdminApi $api, string $name, string $ref, bool $withSecret = true): ExternalSource
    {
        if ($withSecret) {
            $this->secret($ref, $api->token);
        }
        $source = new ExternalSource;
        $source->fill(['name' => $name, 'base_url' => $api->baseUrl, 'secret_ref' => $ref, 'enabled' => true]);
        $source->save();

        return ExternalSource::findForApi($source->id);
    }

    protected function owner(): User
    {
        $user = User::factory()->withTwoFactor()->create();
        $this->actingAs($user);

        return $user;
    }
}
