<?php

namespace App\Http\Controllers;

use App\Models\Agent;
use App\Services\AgentStatementService;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AgentController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:150'], 'active' => ['nullable', 'in:0,1']]);
        $rows = Agent::when($filters['q'] ?? null, fn ($q, $value) => $q->where(fn ($q) => $q->where('name', 'like', '%'.$value.'%')->orWhere('phone', 'like', '%'.$value.'%')->orWhere('email', 'like', '%'.$value.'%')))
            ->when(isset($filters['active']), fn ($q) => $q->where('active', $filters['active']))->orderBy('name')->paginate(20)->withQueryString();

        return view('agents.index', compact('rows'));
    }

    public function create()
    {
        return view('agents.form', ['agent' => new Agent]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $agent = DB::transaction(function () use ($data) {
            $agent = Agent::create($data);
            Audit::record('agents.create', $agent, [], $agent->toArray());

            return $agent;
        });

        return redirect()->route('agents.show', $agent)->with('success', 'Agent added.');
    }

    public function show(Agent $agent, Request $request, AgentStatementService $statements)
    {
        $statement = $request->user()->hasPermission('agents.commission.view') ? $statements->build($agent, $request) : null;

        return view('agents.show', compact('agent', 'statement'));
    }

    public function statement(Agent $agent, Request $request, AgentStatementService $statements)
    {
        $statement = $statements->build($agent, $request);

        return view('agents.statement', compact('agent', 'statement'));
    }

    public function edit(Agent $agent)
    {
        return view('agents.form', compact('agent'));
    }

    public function update(Request $request, Agent $agent)
    {
        $data = $this->validated($request);
        DB::transaction(function () use ($agent, $data) {
            $agent = Agent::whereKey($agent->id)->lockForUpdate()->firstOrFail();
            $before = $agent->toArray();
            $agent->update($data);
            Audit::record('agents.edit', $agent, $before, $agent->toArray());
        });

        return redirect()->route('agents.show', $agent)->with('success', 'Agent saved. Earlier commission snapshots are preserved.');
    }

    public function deactivate(Agent $agent)
    {
        DB::transaction(function () use ($agent) {
            $agent = Agent::whereKey($agent->id)->lockForUpdate()->firstOrFail();
            $before = $agent->toArray();
            $agent->update(['active' => false]);
            Audit::record('agents.deactivate', $agent, $before, $agent->toArray());
        });

        return back()->with('success', 'Agent deactivated. Existing sales and commission records are preserved.');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:150'], 'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:150'], 'address' => ['nullable', 'string', 'max:2000'], 'notes' => ['nullable', 'string', 'max:2000'],
            'commission_type' => ['required', 'in:PERCENT,FIXED'],
            'commission_basis' => ['sometimes', 'required', 'in:BILL,PROFIT'],
            'commission_value' => ['required', 'numeric', 'regex:/^\d{1,12}(\.\d{1,2})?$/D', 'min:0', 'max:'.($request->input('commission_type') === 'PERCENT' ? '100' : '999999999999.99')],
            'active' => ['sometimes', 'boolean', Rule::prohibitedIf(! $request->user()->hasPermission('agents.deactivate'))],
        ]);
    }
}
