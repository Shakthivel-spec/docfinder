@props(['class' => ''])
{{-- A doctor portrait in a gradient circle with a mint ring (home hero and sign-in pages). The photograph is a licensed stock
     photo from Pexels (credits: public/images/hero/CREDITS.md): replace public/images/hero/doctor-young.webp with your own
     doctor's photo (keep a similar crop) when you have one. --}}
<div {{ $attributes->merge(['class' => 'portrait relative aspect-square w-full '.$class]) }}>
    <span class="portrait-ring" aria-hidden="true"></span>
    <span class="portrait-disc">
        <img src="{{ asset('images/hero/doctor-young.webp') }}" alt="A smiling young woman doctor in a white coat and teal scrubs" width="1000" height="1500"
             class="portrait-img" fetchpriority="high">
    </span>
</div>
