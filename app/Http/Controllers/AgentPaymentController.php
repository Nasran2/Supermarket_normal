<?php

namespace App\Http\Controllers;

use App\Models\Agent;
use App\Models\AgentPayment;
use App\Services\AgentPaymentService;
use App\Support\Money;
use Illuminate\Http\Request;

class AgentPaymentController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'agent_id' => ['nullable', 'integer', 'exists:agents,id'], 'q' => ['nullable', 'string', 'max:150'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', ...($request->filled('from') ? ['after_or_equal:from'] : [])],
            'range' => ['nullable', 'in:all,today,last7,month,custom'],
        ]);
        $range = $filters['range'] ?? ($request->filled('from') || $request->filled('to') ? 'custom' : 'all');
        [$from, $to] = match ($range) {
            'today' => [today()->toDateString(), today()->toDateString()],
            'last7' => [today()->subDays(6)->toDateString(), today()->toDateString()],
            'month' => [today()->startOfMonth()->toDateString(), today()->toDateString()],
            'custom' => [$filters['from'] ?? null, $filters['to'] ?? null],
            default => [null, null],
        };
        $agents = Agent::orderBy('name')->get();
        $query = AgentPayment::with(['agent', 'user'])
            ->when($filters['agent_id'] ?? null, fn ($q, $id) => $q->where('agent_id', $id))
            ->when($from, fn ($q, $date) => $q->whereDate('paid_on', '>=', $date))
            ->when($to, fn ($q, $date) => $q->whereDate('paid_on', '<=', $date))
            ->when($filters['q'] ?? null, fn ($q, $term) => $q->where(fn ($q) => $q->where('reference', 'like', '%'.$term.'%')->orWhere('notes', 'like', '%'.$term.'%')->orWhereHas('agent', fn ($q) => $q->where('name', 'like', '%'.$term.'%'))));
        $totalPaid = Money::sum((clone $query)->pluck('amount'));
        $paidAgents = (clone $query)->distinct()->count('agent_id');
        $rows = $query->orderByDesc('paid_on')->orderByDesc('id')->paginate(20)->withQueryString();

        return view('agents.payments', compact('agents', 'rows', 'totalPaid', 'paidAgents', 'range', 'from', 'to'));
    }

    public function store(Request $request, AgentPaymentService $payments)
    {
        $payment = $payments->record($request->all());

        return redirect()->route('agents.payments.index', ['agent_id' => $payment->agent_id])->with('success', 'Agent payment recorded.');
    }
}
