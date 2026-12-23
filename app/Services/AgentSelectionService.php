<?php

namespace App\Services;

use App\Models\Agent;
use App\Models\User;
use App\Support\Agents;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class AgentSelectionService
{
    public function snapshots(array $data, User $user, bool $lock = false): array
    {
        if (! array_key_exists('agent_id', $data) && ! array_key_exists('agent_ids', $data)) {
            return [];
        }
        abort_unless(Agents::enabled(), 404);
        abort_unless($user->hasPermission('agents.assign'), 403);
        $input = Validator::make($data, [
            'agent_id' => ['sometimes', 'nullable', 'integer', 'min:1', 'prohibits:agent_ids'],
            'agent_ids' => ['sometimes', 'array', 'list', 'max:50', 'prohibits:agent_id'],
            'agent_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
        ])->validate();
        $ids = array_map('intval', $input['agent_ids'] ?? (! empty($input['agent_id']) ? [$input['agent_id']] : []));
        if (! $ids) {
            return [];
        }
        sort($ids);
        $query = Agent::whereIn('id', $ids)->where('active', true)->orderBy('id');
        if ($lock) {
            $query->lockForUpdate();
        }
        $agents = $query->get();
        if ($agents->count() !== count($ids)) {
            throw ValidationException::withMessages(['agent_ids' => 'Choose active agents or remove the unavailable selection.']);
        }

        return $agents->map(fn ($agent) => ['id' => $agent->id, 'commission_type' => $agent->commission_type, 'commission_basis' => $agent->commission_basis, 'commission_value' => $agent->commission_value])->all();
    }

    public function snapshot(array $data, User $user, bool $lock = false): ?array
    {
        return $this->snapshots($data, $user, $lock)[0] ?? null;
    }
}
