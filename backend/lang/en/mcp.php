<?php

return [
    'project_not_found' => 'Project not found. Use the project name, the project code (PRJ-0003) or the id from list-projects; if the name matches several projects, use the code.',
    'task_not_found' => 'Task not found in this project. Get the task id with list-tasks or get-project.',
    'nothing_to_change' => 'Give at least one of status, progress or description.',
    'owner_only' => 'Only the dashboard owner can create projects.',
    'authorize_failed' => 'Signing in for the connection failed. Open the dashboard, sign in and try again from Claude.',
    'search_needs_term' => 'Give a search term of at least 2 characters or one or more tags.',
    'no_pending' => 'No connection request is waiting. Start connecting again from Claude.',
    'client_not_found' => 'This AI connection does not exist (any more) or was already revoked.',
    'builder_token_invalid' => 'This builder token is unknown, revoked or expired. Create a new token in the dashboard (Settings → Connections → Builder tokens).',
    'builder_token_not_found' => 'This builder token does not exist (any more) or was already revoked.',
    'builder_token_limit' => 'This builder already has the maximum number of active builder tokens. Revoke one first.',
    'builder_token_not_builder' => 'Choose a user with the builder role who is not blocked.',
    'house_missing' => 'There is no house file yet. The owner uploads the first one in the dashboard (Settings → Connections → Home Assistant).',
    'house_path' => 'Nothing was saved: ":path" is not in the house file. Read the part above it with get-house-file.',
    'house_light_off' => 'This server does not compute light: the container for it is not set up here.',
    'house_light_base' => 'Nothing was stored: this light belongs to another version of the room than the one shown now. First place the room itself with prepare-house-room-upload.',
    'house_invalid' => 'Nothing was saved: the house file would no longer be valid (:reason)',
];
