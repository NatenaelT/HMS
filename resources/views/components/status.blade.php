@props(['value' => '', 'label' => null])
@php
    // Maps an operational/financial status string to an accessible status chip
    // (dot + label, never colour alone). DS-16. Extend the map as modules need.
    $v = strtolower(trim((string) $value));
    $map = [
        'ok' => ['active','approved','paid','completed','confirmed','open','online','ready','seated','checked_in','in_house','published','resolved','succeeded','success','done','posted','verified'],
        'warn' => ['pending','processing','synchronizing','preparing','accepted','due','partial','draft','booked','grace','scheduled','on_hold','hold','awaiting'],
        'err' => ['rejected','unpaid','failed','cancelled','canceled','suspended','expired','offline','void','voided','no_show','overdue','error','declined'],
        'info' => ['new','inactive','archived','served','checked_out','sent','queued'],
    ];
    $tone = 'muted';
    foreach ($map as $t => $list) { if (in_array($v, $list, true)) { $tone = $t; break; } }
    $text = $label ?? \Illuminate\Support\Str::of($value)->replace('_', ' ')->title();
@endphp
<span {{ $attributes->merge(['class' => "status-chip status-chip--{$tone}"]) }}>{{ $text }}</span>
