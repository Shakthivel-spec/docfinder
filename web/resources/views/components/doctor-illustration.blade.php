@props(['class' => 'h-full w-auto'])
{{-- A drawn woman doctor (flat vector, original artwork: no photograph, no real person). Used where the site had a stock photo of a
     woman doctor. She breathes (floats) and blinks. To use a photograph instead, replace this component in landing.blade.php and
     layouts/guest.blade.php with <img src="{{ asset('images/hero/doctor-female.webp') }}">. --}}
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 440 560" {{ $attributes->merge(['class' => $class, 'role' => 'img', 'aria-label' => 'A woman doctor in a white coat with a stethoscope']) }}>
    <defs>
        <linearGradient id="di-halo" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#b9ebe4"/><stop offset="1" stop-color="#7fd0c6"/></linearGradient>
        <linearGradient id="di-coat" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#ffffff"/><stop offset="1" stop-color="#e6f1f0"/></linearGradient>
        <linearGradient id="di-skin" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#f0bd97"/><stop offset="1" stop-color="#dc9f78"/></linearGradient>
    </defs>

    {{-- halo --}}
    <circle cx="220" cy="300" r="205" fill="url(#di-halo)" opacity=".55"/>
    <circle cx="220" cy="300" r="165" fill="none" stroke="#ffffff" stroke-opacity=".6" stroke-width="2" stroke-dasharray="4 10"/>

    <g class="animate-float-slow">
        {{-- long hair behind the shoulders --}}
        <path d="M148 250C128 330 140 410 168 440L272 440C300 410 312 330 292 250Z" fill="#1d1b2b"/>

        {{-- coat --}}
        <path d="M30 560C30 452 96 398 190 384L250 384C344 398 410 452 410 560Z" fill="url(#di-coat)" stroke="#cfe3e0" stroke-width="2"/>
        {{-- scrub top (V-neck) --}}
        <path d="M176 386L220 478L264 386Z" fill="#0b7f76"/>
        <path d="M176 386L220 478L264 386" fill="none" stroke="#0a625b" stroke-width="3" stroke-linejoin="round"/>
        {{-- lapels --}}
        <path d="M176 386L206 470L150 560L96 560C100 470 130 410 176 386Z" fill="#ffffff" stroke="#cfe3e0" stroke-width="2"/>
        <path d="M264 386L234 470L290 560L344 560C340 470 310 410 264 386Z" fill="#ffffff" stroke="#cfe3e0" stroke-width="2"/>
        {{-- pocket + ID badge --}}
        <rect x="302" y="470" width="58" height="40" rx="7" fill="#ffffff" stroke="#0b7f76" stroke-width="2"/>
        <path d="M331 480v20M321 490h20" stroke="#0b7f76" stroke-width="4" stroke-linecap="round"/>
        <rect x="88" y="498" width="44" height="6" rx="3" fill="#0b7f76" opacity=".35"/>

        {{-- stethoscope --}}
        <path d="M184 392C168 360 176 338 198 344M256 392C272 360 264 338 242 344" fill="none" stroke="#33415a" stroke-width="5" stroke-linecap="round"/>
        <path d="M184 392C176 452 206 500 232 488" fill="none" stroke="#33415a" stroke-width="5" stroke-linecap="round"/>
        <circle cx="236" cy="488" r="13" fill="#cfd8e3" stroke="#33415a" stroke-width="4"/>

        {{-- neck + head --}}
        <path d="M196 322H244V392C232 408 208 408 196 392Z" fill="url(#di-skin)"/>
        <path d="M196 360C212 372 232 372 244 360V376C230 388 210 388 196 376Z" fill="#c98c66" opacity=".35"/>
        <ellipse cx="220" cy="262" rx="64" ry="76" fill="url(#di-skin)"/>
        {{-- ears and earrings --}}
        <ellipse cx="157" cy="270" rx="9" ry="14" fill="#e3a982"/><ellipse cx="283" cy="270" rx="9" ry="14" fill="#e3a982"/>
        <circle cx="157" cy="292" r="5" fill="#f2c14e"/><circle cx="283" cy="292" r="5" fill="#f2c14e"/>

        {{-- hair front: a centre parting and a bun --}}
        <circle cx="220" cy="118" r="30" fill="#1d1b2b"/>
        <path d="M152 262C140 170 196 128 224 130C282 132 300 200 288 262C282 226 262 196 224 190C186 192 160 222 152 262Z" fill="#1d1b2b"/>
        <path d="M220 134C214 160 200 180 176 196" fill="none" stroke="#3a3752" stroke-width="3" stroke-linecap="round"/>

        {{-- face --}}
        <path d="M186 240q10-8 22 0M232 240q10-8 22 0" fill="none" stroke="#1d1b2b" stroke-width="4" stroke-linecap="round"/>
        <ellipse class="eye-blink" cx="197" cy="262" rx="7" ry="9" fill="#1d1b2b"/>
        <ellipse class="eye-blink" cx="243" cy="262" rx="7" ry="9" fill="#1d1b2b"/>
        <circle cx="199.5" cy="259" r="2.3" fill="#fff"/><circle cx="245.5" cy="259" r="2.3" fill="#fff"/>
        <path d="M220 268c-3 10-6 16 0 18" fill="none" stroke="#c98c66" stroke-width="3" stroke-linecap="round"/>
        <path d="M200 304Q220 324 240 304" fill="none" stroke="#b44a3a" stroke-width="5" stroke-linecap="round"/>
        <circle cx="184" cy="292" r="11" fill="#f08a7a" opacity=".28"/><circle cx="256" cy="292" r="11" fill="#f08a7a" opacity=".28"/>
        <circle cx="220" cy="224" r="4.5" fill="#d9363e"/>
    </g>

    {{-- floating plus signs --}}
    <g fill="none" stroke="#0b7f76" stroke-width="5" stroke-linecap="round" opacity=".65">
        <path class="animate-flash" d="M70 170v24M58 182h24"/>
        <path class="animate-flash" style="animation-delay:.9s" d="M372 120v20M362 130h20"/>
        <path class="animate-flash" style="animation-delay:1.6s" d="M352 330v16M344 338h16"/>
    </g>
</svg>
