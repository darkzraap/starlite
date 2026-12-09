@if (! $a->jam_in)
    <span class="ui-badge ui-badge-belum">Belum clock-in</span>
@elseif (strcasecmp((string) $a->status_in, 'Late') === 0)
    <span class="ui-badge ui-badge-telat">Terlambat</span>
@else
    <span class="ui-badge ui-badge-hadir">Tepat waktu</span>
@endif
@if ($a->jam_in && ! $a->jam_out)
    <span class="ui-badge ui-badge-belum">Belum clock-out</span>
@elseif ($a->isLateOut())
    <span class="ui-badge ui-badge-telat" title="{{ $a->late_out_reason }}">Clock-out susulan</span>
@endif
