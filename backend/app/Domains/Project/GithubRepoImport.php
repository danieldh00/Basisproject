<?php

namespace App\Domains\Project;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A repository of the GitHub App installation that already got (or was matched to) a project (ADR 0021).
 * Keyed on GitHub's repository id, so a rename does not create a second project and a project the owner
 * deleted is not created again.
 *
 * @property string $id
 * @property int $repo_id
 * @property string $full_name
 * @property string|null $project_id
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class GithubRepoImport extends Model
{
    use HasUuids;

    /** @var list<string> */
    protected $fillable = ['repo_id', 'full_name', 'project_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'repo_id' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
