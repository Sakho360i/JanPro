<?php

namespace App\Http\Controllers\Admin;

use App\Enums\MessageChannel;
use App\Http\Controllers\Controller;
use App\Models\OutboundMessage;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/** Historique centralisé de tous les envois (relances, reçus, absences, annonces, messages). */
class OutboundLogController extends Controller
{
    public function __invoke(Request $request): View
    {
        $filters = $request->validate([
            'canal' => ['nullable', 'in:'.implode(',', array_column(MessageChannel::cases(), 'value'))],
            'motif' => ['nullable', 'in:'.implode(',', array_keys(OutboundMessage::PURPOSES))],
            'du' => ['nullable', 'date'],
            'au' => ['nullable', 'date'],
            'q' => ['nullable', 'string', 'max:60'],
        ]);

        $query = OutboundMessage::query()
            ->with(['student.classroom', 'sender', 'announcement'])
            ->when($filters['canal'] ?? null, fn ($q, $v) => $q->where('channel', $v))
            ->when($filters['motif'] ?? null, fn ($q, $v) => $q->where('purpose', $v))
            ->when($filters['du'] ?? null, fn ($q, $v) => $q->where('created_at', '>=', Carbon::parse($v)->startOfDay()))
            ->when($filters['au'] ?? null, fn ($q, $v) => $q->where('created_at', '<=', Carbon::parse($v)->endOfDay()))
            ->when($filters['q'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w
                ->where('recipient', 'like', "%{$v}%")
                ->orWhereHas('student', fn ($s) => $s->where('first_name', 'like', "%{$v}%")->orWhere('last_name', 'like', "%{$v}%"))));

        $totals = (clone $query)->reorder()->selectRaw('channel, count(*) as n')->groupBy('channel')->pluck('n', 'channel');

        return view('admin.envois', [
            'messages' => $query->latest('id')->paginate(50)->withQueryString(),
            'totals' => $totals,
            'filters' => $filters,
            'channels' => MessageChannel::cases(),
            'purposes' => OutboundMessage::PURPOSES,
        ]);
    }
}
