<?php

namespace App\Services;

use App\Models\Agent;
use App\Models\AgentPayment;
use App\Support\Agents;
use App\Support\Audit;
use App\Support\Money;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class AgentPaymentService
{
    public function record(array $input): AgentPayment
    {
        abort_unless(Agents::enabled(), 404);
        abort_unless(auth()->user()?->hasPermission('agents.commission.view') && auth()->user()?->hasPermission('agents.commission.pay'), 403);
        $data = Validator::make($input, [
            'agent_id' => ['required', 'integer', 'exists:agents,id'],
            'paid_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'amount' => ['required', 'numeric', 'regex:/^\d{1,12}(\.\d{1,2})?$/D', 'gt:0', 'max:999999999999.99'],
            'reference' => ['nullable', 'string', 'max:150'], 'notes' => ['nullable', 'string', 'max:2000'],
            'request_token' => ['required', 'uuid'],
        ])->validate();
        $data = array_replace($data, ['amount' => Money::round((string) $data['amount']), 'reference' => $data['reference'] ?? null, 'notes' => $data['notes'] ?? null, 'user_id' => auth()->id()]);
        try {
            return DB::transaction(function () use ($data) {
                Agent::whereKey($data['agent_id'])->lockForUpdate()->firstOrFail();
                if ($existing = AgentPayment::where('request_token', $data['request_token'])->first()) {
                    return $this->retry($existing, $data);
                }
                $payment = AgentPayment::create($data);
                Audit::record('agents.commission.payment', $payment, [], $payment->toArray());

                return $payment;
            }, 3);
        } catch (UniqueConstraintViolationException $e) {
            $existing = AgentPayment::where('request_token', $data['request_token'])->first();
            if (! $existing) {
                throw $e;
            }

            return $this->retry($existing, $data);
        }
    }

    private function retry(AgentPayment $payment, array $data): AgentPayment
    {
        foreach ($data as $key => $value) {
            $stored = $key === 'paid_on' ? $payment->paid_on->toDateString() : $payment->getAttribute($key);
            if ((string) $stored !== (string) $value) {
                throw ValidationException::withMessages(['request_token' => 'This form was already used for another payment. Reload before recording a different payment.']);
            }
        }

        return $payment;
    }
}
