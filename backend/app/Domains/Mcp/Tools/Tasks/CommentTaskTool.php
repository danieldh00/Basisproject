<?php

namespace App\Domains\Mcp\Tools\Tasks;

use App\Domains\Mcp\McpAudit;
use App\Domains\Mcp\McpInput;
use App\Domains\Mcp\McpRoles;
use App\Domains\Project\TaskComment;
use App\Domains\Project\TaskComments;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

/**
 * Adds a line to a task's conversation (ADR 0037): a question for the owner, progress, or the answer to a question.
 */
#[IsIdempotent(false)]
#[Name('comment-task')]
#[Description('Plaatst een reactie bij een taak: een vraag aan de eigenaar, voortgang of een toelichting. Stel je een vraag, zet de taak daarna op waiting met set-task-status. Een taak van een melding (TAK-…) krijgt zijn reactie bij de melding (comment-request).')]
final class CommentTaskTool extends Tool
{
    use TaskToolSupport;

    /** The owner and builders (ADR 0028). */
    public function shouldRegister(): bool
    {
        return McpRoles::builder();
    }

    public function handle(Request $request, TaskComments $comments, McpAudit $audit): Response
    {
        $input = $request->validate([
            'project' => ['required', 'string', 'max:64'],
            'task' => ['required', 'uuid'],
            'text' => ['required', 'string', 'max:'.TaskComment::MAX_LENGTH],
        ]);
        $projectId = $this->projectFrom($request, McpInput::string($input, 'project') ?? '');
        if ($projectId instanceof Response) {
            return $projectId;
        }
        $text = McpInput::string($input, 'text') ?? '';
        if ($text === '') {
            return Response::error('Geef een reactie (text) mee.');
        }

        try {
            $comment = $comments->add($projectId, self::taskId($input), $this->actor($request)->id, $text, 'mcp');
        } catch (ModelNotFoundException) {
            return Response::error(__('mcp.task_not_found'));
        }
        $audit->record($request, 'task_commented', ['project' => $projectId, 'task' => self::taskId($input)]);

        return Response::json(['comment' => $comment]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'project' => $schema->string()->description('Projectnaam ("AquaTech"), projectcode (PRJ-0003) of id')->required(),
            'task' => $schema->string()->format('uuid')->description('Id van de taak (uit list-tasks)')->required(),
            'text' => $schema->string()->max(TaskComment::MAX_LENGTH)->description('De reactie, in gewone taal')->required(),
        ];
    }
}
