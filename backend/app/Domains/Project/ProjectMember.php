<?php

namespace App\Domains\Project;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A member's access to one project (ADR 0026). The owner sees every project and has no rows here.
 *
 * @property string $id
 * @property string $project_id
 * @property string $user_id
 * @property bool $is_tester may judge every "te testen" task of the project (ADR 0076)
 * @property CarbonImmutable $created_at
 */
final class ProjectMember extends Model
{
    use HasUuids;

    public const null UPDATED_AT = null;

    protected $table = 'project_members';

    protected $fillable = ['project_id', 'user_id'];

    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime', 'is_tester' => 'boolean'];
    }
}
