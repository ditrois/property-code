{{-- Scoped styles: custom page utilities are not included in Filament's prebuilt CSS. --}}
<style>
    .fb-workflow { display: grid; gap: 1.5rem; min-width: 0; }
    .fb-workflow section { border: 1px solid color-mix(in srgb, currentColor 18%, transparent); border-radius: .75rem; padding: 1.25rem; }
    .fb-workflow h2 { font-size: 1.125rem; font-weight: 600; margin-bottom: .75rem; }
    .fb-workflow p { margin: .75rem 0; line-height: 1.6; }
    .fb-workflow a { text-decoration: underline; text-underline-offset: 3px; }
    .fb-workflow label { display: block; margin: .75rem 0; }
    .fb-workflow input:not([type=checkbox]), .fb-workflow select, .fb-workflow textarea { border: 1px solid color-mix(in srgb, currentColor 35%, transparent); border-radius: .5rem; padding: .625rem; background: transparent; color: inherit; max-width: 100%; }
    .fb-workflow input[type=url], .fb-workflow textarea { display: block; width: 100%; margin-top: .5rem; }
    .fb-workflow table { width: 100%; border-collapse: collapse; text-align: left; }
    .fb-workflow th, .fb-workflow td { padding: .875rem; vertical-align: top; border-bottom: 1px solid color-mix(in srgb, currentColor 15%, transparent); }
    .fb-workflow th { font-size: .875rem; font-weight: 600; }
    .fb-workflow pre { white-space: pre-wrap; overflow-wrap: anywhere; font-size: .8125rem; line-height: 1.5; max-width: 36rem; }
    .fb-workflow [role=alert] { border-left: 3px solid #d97706; padding: .5rem .75rem; }
    .fb-workflow details { margin-top: .75rem; }
    .fb-workflow summary { cursor: pointer; text-decoration: underline; }
    .fb-workflow .fb-table-scroll { overflow-x: auto; }
</style>
<div class="fb-workflow">{{ $slot }}</div>
