@php
    use App\Enums\CashMovementType;
    use App\Enums\PaymentMethod;
    use App\Support\Money;

    $printedAt = now($tz);
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Rekap Shift {{ $shift->user->name }} — {{ $shift->opened_at->timezone($tz)->format('d/m/Y') }}</title>
    <style>
        :root { --paper: {{ $paperWidth }}mm; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #eef0f3; color: #000; font: 13px/1.45 ui-monospace, Menlo, Consolas, "Courier New", monospace; }
        .wrap { padding: 24px 16px; display: flex; flex-direction: column; align-items: center; gap: 14px; }
        .ticket { width: 100%; max-width: 380px; background: #fff; padding: 16px; border-radius: 6px; }
        .center { text-align: center; }
        .bold { font-weight: 800; }
        .title { font-size: 16px; font-weight: 800; }
        .muted { color: #444; font-size: 12px; }
        hr { border: 0; border-top: 1px dashed #000; margin: 8px 0; }
        .row { display: flex; justify-content: space-between; gap: 8px; }
        .row span:last-child { text-align: right; white-space: nowrap; }
        .section { font-weight: 800; margin: 4px 0 2px; }
        .no-print { display: flex; gap: 8px; }
        .no-print button, .no-print a { font: 600 13px system-ui, sans-serif; padding: 9px 16px; border-radius: 10px; border: 1px solid #ccd; background: #fff; color: #000; cursor: pointer; text-decoration: none; }
        @media print {
            @page { size: var(--paper) auto; margin: 0; }
            body { background: #fff; }
            .wrap { padding: 0; }
            .ticket { width: var(--paper); max-width: none; padding: 3mm 3mm 8mm; border-radius: 0; }
            .no-print { display: none; }
        }
    </style>
</head>
<body>
<div class="wrap">
    <div class="ticket">
        <div class="center title">REKAP SHIFT KASIR</div>
        <div class="center bold">{{ $shift->outlet->business->name }}</div>
        <div class="center">{{ $shift->outlet->name }}</div>
        <hr>
        <div class="row"><span>Kasir</span><span>{{ $shift->user->name }}</span></div>
        <div class="row"><span>Buka</span><span>{{ $shift->opened_at->timezone($tz)->format('d/m/Y H:i') }}</span></div>
        <div class="row"><span>Tutup</span><span>{{ $shift->closed_at ? $shift->closed_at->timezone($tz)->format('d/m/Y H:i') : '—' }}</span></div>
        @if ($shift->closer)
            <div class="row"><span>Ditutup oleh</span><span>{{ $shift->closer->name }}</span></div>
        @endif
        <div class="row"><span>Status</span><span>{{ $shift->status->label() }}</span></div>

        <hr>
        <div class="section">KAS DI LACI</div>
        <div class="row"><span>Modal awal</span><span>{{ Money::format($summary['opening_cash']) }}</span></div>
        <div class="row"><span>Penjualan tunai</span><span>{{ Money::format($summary['cash_sales']) }}</span></div>
        <div class="row"><span>Kas masuk</span><span>{{ Money::format($summary['cash_in']) }}</span></div>
        <div class="row"><span>Kas keluar</span><span>-{{ Money::format($summary['cash_out']) }}</span></div>
        @if (($summary['cash_refunds'] ?? 0) > 0)
            <div class="row"><span>Refund tunai</span><span>-{{ Money::format($summary['cash_refunds']) }}</span></div>
        @endif
        <div class="row bold"><span>Kas ekspektasi</span><span>{{ Money::format($summary['expected_cash']) }}</span></div>
        @unless ($shift->isOpen())
            <div class="row"><span>Kas aktual</span><span>{{ Money::format($shift->actual_cash) }}</span></div>
            <div class="row bold"><span>Selisih</span><span>{{ $shift->cash_difference > 0 ? '+' : '' }}{{ Money::format($shift->cash_difference) }}</span></div>
        @endunless

        <hr>
        <div class="section">PENERIMAAN</div>
        @forelse ($summary['payments_by_method'] ?? [] as $method => $amount)
            <div class="row"><span>{{ PaymentMethod::tryFrom($method)?->label() ?? $method }}</span><span>{{ Money::format($amount) }}</span></div>
        @empty
            <div class="muted">Belum ada pembayaran.</div>
        @endforelse
        <div class="row bold"><span>Total diterima</span><span>{{ Money::format($summary['payments_total'] ?? 0) }}</span></div>
        <div class="row"><span>Order dibayar</span><span>{{ $summary['orders_paid'] ?? 0 }}</span></div>
        @if (($summary['discount_total'] ?? 0) > 0)
            <div class="row"><span>Total diskon</span><span>{{ Money::format($summary['discount_total']) }}</span></div>
        @endif

        @if ($shift->movements->isNotEmpty())
            <hr>
            <div class="section">KAS MASUK / KELUAR</div>
            @foreach ($shift->movements as $movement)
                <div class="row">
                    <span>{{ $movement->created_at->timezone($tz)->format('H:i') }} {{ $movement->reason }}</span>
                    <span>{{ $movement->type === CashMovementType::In ? '+' : '-' }}{{ Money::format($movement->amount) }}</span>
                </div>
            @endforeach
        @endif

        @if ($shift->opening_note || $shift->closing_note)
            <hr>
            @if ($shift->opening_note)<div>Catatan buka: {{ $shift->opening_note }}</div>@endif
            @if ($shift->closing_note)<div>Catatan tutup: {{ $shift->closing_note }}</div>@endif
        @endif

        <hr>
        <div class="center muted">Dicetak {{ $printedAt->format('d/m/Y H:i') }}</div>
        <br>
        <div class="row" style="margin-top:18px"><span>Kasir</span><span>Supervisor</span></div>
        <div class="row" style="margin-top:28px"><span>(............)</span><span>(............)</span></div>
    </div>
    <div class="no-print">
        <button type="button" onclick="window.print()">🖨 Cetak</button>
        <a href="{{ route('shifts.show', $shift) }}">Kembali</a>
    </div>
</div>
@if ($autoPrint)
    <script>window.addEventListener('load', () => setTimeout(() => { try { window.print(); } catch (e) {} }, 300));</script>
@endif
</body>
</html>
