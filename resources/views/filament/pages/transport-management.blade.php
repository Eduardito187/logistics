{{--
    Cockpit de gestión de transporte (TMS, ROADMAP 3.4) — flota propia y tercerizada en una sola vista, con
    sus viajes (tracks), estado y costo del período, y los totales combinados. Capa `.distrack-cockpit`.
    Texto visible en INGLÉS (regla 5). NUNCA UUID: vehículo por placa, transportista por nombre.
--}}
@php
    $b = $this->board;
    $period = $b['period'];
    $own = $b['own'];
    $carrier = $b['carrier'];
    $totals = $b['totals'];
@endphp

<x-filament-panels::page>
    <div class="distrack-cockpit">
        <div class="ck-hub__head">
            <div class="ck-hub__id">
                <div style="min-width:0">
                    <div class="ck-hub__title">Transport management</div>
                    <div class="ck-hub__sub">Own fleet and outsourced transport — tracks and cost, in one place</div>
                </div>
            </div>
            <div class="ck-hub__actions" style="display:flex;gap:.4rem;align-items:center">
                <span class="ck-card__eyebrow" style="margin:0">{{ $period['from'] }} → {{ $period['to'] }}</span>
                @foreach([7 => '7 days', 30 => '30 days', 90 => '90 days'] as $value => $label)
                    <button type="button" wire:click="setPeriod({{ $value }})"
                        class="ck-pill {{ $period['days'] === $value ? 'ck-pill--agent' : '' }}"
                        style="cursor:pointer;border:0">{{ $label }}</button>
                @endforeach
            </div>
        </div>

        {{-- ─────────────── Combined totals ─────────────── --}}
        <div class="ck-card ck-section">
            <div class="ck-card__eyebrow">Combined total</div>
            <div class="ck-grid ck-grid--4" style="margin-top:.6rem">
                <div class="ck-stat ck-stat--agent">
                    <div class="ck-stat__label">Total transport cost</div>
                    <div class="ck-stat__value">{{ $totals['cost_label'] }}</div>
                </div>
                <div class="ck-stat">
                    <div class="ck-stat__label">Total trips</div>
                    <div class="ck-stat__value">{{ number_format($totals['trips']) }}</div>
                </div>
                <div class="ck-stat ck-stat--positive">
                    <div class="ck-stat__label">Own share</div>
                    <div class="ck-stat__value">{{ $totals['own_share_pct'] }}%</div>
                </div>
                <div class="ck-stat ck-stat--warning">
                    <div class="ck-stat__label">Outsourced share</div>
                    <div class="ck-stat__value">{{ $totals['carrier_share_pct'] }}%</div>
                </div>
            </div>
        </div>

        <div class="ck-grid ck-grid--2">
            {{-- ─────────────── Own fleet ─────────────── --}}
            <div class="ck-card ck-section">
                <div class="ck-card__eyebrow">Own fleet</div>

                <div class="ck-grid ck-grid--4" style="margin-top:.6rem">
                    <div class="ck-stat ck-stat--agent">
                        <div class="ck-stat__label">Operating cost (TCO)</div>
                        <div class="ck-stat__value">{{ $own['cost_label'] }}</div>
                    </div>
                    <div class="ck-stat">
                        <div class="ck-stat__label">Trips</div>
                        <div class="ck-stat__value">{{ number_format($own['trips']) }}</div>
                    </div>
                    <div class="ck-stat">
                        <div class="ck-stat__label">Kilometers</div>
                        <div class="ck-stat__value">{{ number_format($own['kilometers']) }}</div>
                    </div>
                    <div class="ck-stat ck-stat--positive">
                        <div class="ck-stat__label">Cost per km</div>
                        <div class="ck-stat__value">{{ $own['cost_per_km_label'] }}</div>
                    </div>
                </div>

                <div class="ck-events" style="margin-top:.9rem">
                    @forelse($own['tracks'] as $t)
                        <div class="ck-event" wire:key="own-{{ md5($t['title'].$t['subtitle'].$t['metric'].$loop->index) }}">
                            <span class="ck-event__ic"></span>
                            <span class="ck-event__tx">
                                {{ $t['title'] }}
                                <small>{{ $t['subtitle'] }} · {{ $t['metric'] }}</small>
                            </span>
                            <span class="ck-pill {{ $t['tone'] ? 'ck-pill--'.$t['tone'] : '' }}">{{ $t['status_label'] }}</span>
                        </div>
                    @empty
                        <div class="ck-empty">
                            <div class="ck-empty__title">No own-fleet trips in this period</div>
                            <div class="ck-empty__hint">Departures logged in FleetOps show up here with their distance and cost.</div>
                        </div>
                    @endforelse
                </div>
            </div>

            {{-- ─────────────── Outsourced (carriers) ─────────────── --}}
            <div class="ck-card ck-section">
                <div class="ck-card__eyebrow">Outsourced carriers</div>

                <div class="ck-grid ck-grid--4" style="margin-top:.6rem">
                    <div class="ck-stat ck-stat--agent">
                        <div class="ck-stat__label">Settled cost</div>
                        <div class="ck-stat__value">{{ $carrier['cost_label'] }}</div>
                    </div>
                    <div class="ck-stat">
                        <div class="ck-stat__label">Trips</div>
                        <div class="ck-stat__value">{{ number_format($carrier['trips']) }}</div>
                    </div>
                    <div class="ck-stat">
                        <div class="ck-stat__label">Settlements</div>
                        <div class="ck-stat__value">{{ number_format($carrier['settlements']) }}</div>
                    </div>
                    <div class="ck-stat">
                        <div class="ck-stat__label">Carriers</div>
                        <div class="ck-stat__value">{{ number_format($carrier['carriers']) }}</div>
                    </div>
                </div>

                <div class="ck-events" style="margin-top:.9rem">
                    @forelse($carrier['tracks'] as $t)
                        <div class="ck-event" wire:key="car-{{ md5($t['title'].$t['subtitle'].$t['metric'].$loop->index) }}">
                            <span class="ck-event__ic {{ $t['tone'] === 'danger' ? 'ck-event__ic--red' : '' }}"></span>
                            <span class="ck-event__tx">
                                {{ $t['title'] }}
                                <small>{{ $t['subtitle'] }} · {{ $t['metric'] }}</small>
                            </span>
                            <span class="ck-pill {{ $t['tone'] ? 'ck-pill--'.$t['tone'] : '' }}">{{ $t['status_label'] }}</span>
                        </div>
                    @empty
                        <div class="ck-empty">
                            <div class="ck-empty__title">No outsourced trips in this period</div>
                            <div class="ck-empty__hint">Carrier trips and their settlements show up here as third-party cost.</div>
                        </div>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
</x-filament-panels::page>
