@props(['class' => ''])
{{-- Original vector artwork: glossy green human lungs with the trachea and bronchial tree (decorative, used in the home hero).
     Colours follow the site's green; ids are prefixed "lu-" and the component is used once per page. --}}
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 460" {{ $attributes->merge(['class' => $class, 'aria-hidden' => 'true', 'focusable' => 'false']) }}>
    <defs>
        <linearGradient id="lu-r" x1="0.1" y1="0" x2="0.9" y2="1"><stop offset="0" stop-color="#c9f7e6"/><stop offset="0.45" stop-color="#4fd8aa"/><stop offset="1" stop-color="#0c7f66"/></linearGradient>
        <linearGradient id="lu-l" x1="0.9" y1="0" x2="0.1" y2="1"><stop offset="0" stop-color="#c9f7e6"/><stop offset="0.45" stop-color="#45d0a2"/><stop offset="1" stop-color="#0a735c"/></linearGradient>
        <linearGradient id="lu-t" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#8fe6c8"/><stop offset="0.5" stop-color="#e9fff6"/><stop offset="1" stop-color="#6fd8b6"/></linearGradient>
        <filter id="lu-soft" x="-30%" y="-30%" width="160%" height="160%"><feGaussianBlur stdDeviation="7"/></filter>
        <filter id="lu-shadow" x="-20%" y="-10%" width="140%" height="140%"><feDropShadow dx="0" dy="16" stdDeviation="14" flood-color="#0a524e" flood-opacity=".32"/></filter>
    </defs>

    <g filter="url(#lu-shadow)">
        {{-- trachea --}}
        <rect x="185" y="8" width="30" height="128" rx="13" fill="url(#lu-t)"/>
        <g stroke="#64cfae" stroke-opacity=".75" stroke-width="2.4" stroke-linecap="round">
            <path d="M189 28h22M189 46h22M189 64h22M189 82h22M189 100h22M189 118h22"/>
        </g>
        {{-- lungs: right lung (left of the picture) and left lung with its notch --}}
        <path d="M178 118C118 130 58 205 52 305C48 375 78 418 130 418C168 418 190 386 190 335L190 168C190 142 186 128 178 118Z" fill="url(#lu-r)"/>
        <path d="M222 122C282 136 342 208 346 302C349 370 322 412 278 412C244 412 222 388 218 352C214 322 202 302 216 264L210 170C208 146 214 130 222 122Z" fill="url(#lu-l)"/>
    </g>

    {{-- glass rim, lobe fissures and soft highlights --}}
    <g fill="none" stroke="#dcfff1" stroke-opacity=".55" stroke-width="2.2" stroke-linecap="round">
        <path d="M178 118C118 130 58 205 52 305C48 375 78 418 130 418C168 418 190 386 190 335L190 168C190 142 186 128 178 118Z"/>
        <path d="M222 122C282 136 342 208 346 302C349 370 322 412 278 412C244 412 222 388 218 352C214 322 202 302 216 264L210 170C208 146 214 130 222 122Z"/>
        <path d="M60 300C110 290 150 300 188 332M58 238C100 246 142 236 187 204" stroke-opacity=".35" stroke-width="3"/>
        <path d="M342 296C302 288 262 298 217 334" stroke-opacity=".35" stroke-width="3"/>
    </g>
    <ellipse cx="108" cy="212" rx="34" ry="78" transform="rotate(-18 108 212)" fill="#fff" fill-opacity=".34" filter="url(#lu-soft)"/>
    <ellipse cx="302" cy="214" rx="30" ry="70" transform="rotate(18 302 214)" fill="#fff" fill-opacity=".30" filter="url(#lu-soft)"/>

    {{-- bronchi and the bronchial tree --}}
    <g fill="none" stroke="#f0fff9" stroke-linecap="round" stroke-opacity=".92">
        <path d="M200 130C200 156 168 166 132 194" stroke-width="13"/>
        <path d="M200 130C200 156 232 166 268 192" stroke-width="12"/>
        <path d="M132 194C112 216 92 236 80 270" stroke-width="6"/>
        <path d="M132 194C128 232 120 266 124 312" stroke-width="6"/>
        <path d="M132 194C150 226 160 256 158 302" stroke-width="5"/>
        <path d="M102 236C88 238 74 233 62 222M96 252C84 264 72 268 60 262M126 262C112 268 100 282 96 296M124 288C110 298 106 316 110 330M157 260C170 268 176 282 174 296" stroke-width="3"/>
        <path d="M268 192C288 214 308 236 320 270" stroke-width="6"/>
        <path d="M268 192C272 232 280 266 276 312" stroke-width="6"/>
        <path d="M268 192C250 226 240 256 242 302" stroke-width="5"/>
        <path d="M298 236C312 238 326 233 338 222M304 252C316 264 328 268 340 262M274 262C288 268 300 282 304 296M276 288C290 298 294 316 290 330M243 260C230 268 224 282 226 296" stroke-width="3"/>
    </g>
</svg>
