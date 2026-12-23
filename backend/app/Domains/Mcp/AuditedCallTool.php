<?php

namespace App\Domains\Mcp;

use App\Domains\Audit\AuditLog;
use App\Domains\Mcp\Tools\Reports\ApproveRequestTool;
use Generator;
use Illuminate\Support\Facades\Auth;
use Laravel\Mcp\Server\Methods\CallTool;
use Laravel\Mcp\Server\ServerContext;
use Laravel\Mcp\Transport\JsonRpcRequest;
use Laravel\Mcp\Transport\JsonRpcResponse;

/**
 * tools/call that logs an attempt to approve by a role that does not have the tool (ADR 0094). The server answers "tool
 * not found" before the tool itself runs, so the tool cannot log it.
 */
final class AuditedCallTool extends CallTool
{
    /**
     * @return JsonRpcResponse|Generator<JsonRpcResponse>
     */
    public function handle(JsonRpcRequest $request, ServerContext $context): Generator|JsonRpcResponse
    {
        if ($request->get('name') === ApproveRequestTool::NAME && ! McpRoles::builder()) {
            $arguments = $request->get('arguments');
            $userId = Auth::id();
            app(AuditLog::class)->record('mcp.report_approval_refused', is_string($userId) ? $userId : null, [
                'report' => null,
                'code' => ApproveRequestTool::code(is_array($arguments) ? ($arguments['request'] ?? null) : null),
                'reason' => 'mcp_approval_role',
            ]);
        }

        return parent::handle($request, $context);
    }
}
