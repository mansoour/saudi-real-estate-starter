{{-- Until staff upload the opening picture (Admin → Home page → Opening): a line drawing of a modern villa with a pool and a palm, in the brand's colours. --}}
<div class="home-hero-illustration">
    <svg viewBox="0 0 800 520" preserveAspectRatio="xMaxYMax meet" class="h-full w-full rtl:-scale-x-100" role="presentation" focusable="false">
        <defs>
            <linearGradient id="hero-sky" x1="0" y1="0" x2="0" y2="1">
                <stop offset="0" stop-color="rgb(var(--accent))" stop-opacity=".28" />
                <stop offset="1" stop-color="rgb(var(--accent))" stop-opacity="0" />
            </linearGradient>
            <linearGradient id="hero-glass" x1="0" y1="0" x2="0" y2="1">
                <stop offset="0" stop-color="#F6E2B8" />
                <stop offset="1" stop-color="#E9C98E" />
            </linearGradient>
            <linearGradient id="hero-water" x1="0" y1="0" x2="1" y2="0">
                <stop offset="0" stop-color="rgb(var(--brand-300))" stop-opacity=".35" />
                <stop offset="1" stop-color="rgb(var(--brand-400))" stop-opacity=".55" />
            </linearGradient>
        </defs>
        <circle cx="610" cy="150" r="200" fill="url(#hero-sky)" />
        {{-- Upper floor and roof slab --}}
        <rect x="372" y="150" width="400" height="14" rx="2" fill="rgb(var(--brand-800))" />
        <rect x="420" y="164" width="320" height="118" fill="#FFFFFF" stroke="rgb(var(--brand-800))" stroke-width="3" />
        <rect x="438" y="182" width="84" height="84" fill="url(#hero-glass)" stroke="rgb(var(--brand-800))" stroke-width="2" />
        <rect x="534" y="182" width="84" height="84" fill="url(#hero-glass)" stroke="rgb(var(--brand-800))" stroke-width="2" />
        <rect x="630" y="182" width="92" height="84" fill="url(#hero-glass)" stroke="rgb(var(--brand-800))" stroke-width="2" />
        {{-- Balcony --}}
        <rect x="392" y="282" width="380" height="10" rx="2" fill="rgb(var(--brand-800))" />
        <path d="M400 282v-26h370v26" fill="none" stroke="rgb(var(--brand-800))" stroke-width="2" opacity=".6" />
        {{-- Ground floor --}}
        <rect x="380" y="292" width="380" height="136" fill="#FFFFFF" stroke="rgb(var(--brand-800))" stroke-width="3" />
        <rect x="398" y="310" width="110" height="118" fill="url(#hero-glass)" stroke="rgb(var(--brand-800))" stroke-width="2" />
        <path d="M453 310v118" stroke="rgb(var(--brand-800))" stroke-width="2" />
        <rect x="524" y="310" width="110" height="118" fill="url(#hero-glass)" stroke="rgb(var(--brand-800))" stroke-width="2" />
        <path d="M579 310v118" stroke="rgb(var(--brand-800))" stroke-width="2" />
        <rect x="650" y="310" width="92" height="118" fill="rgb(var(--brand-100))" stroke="rgb(var(--brand-800))" stroke-width="2" />
        {{-- Terrace, pool and ground --}}
        <path d="M240 428h560" stroke="rgb(var(--brand-800))" stroke-width="3" />
        <rect x="300" y="440" width="420" height="34" rx="6" fill="url(#hero-water)" />
        <path d="M330 456h80M450 462h110M600 452h70" stroke="#FFFFFF" stroke-width="2" stroke-linecap="round" opacity=".8" />
        {{-- Palm --}}
        <path d="M296 428c4-70 10-140 34-206" fill="none" stroke="rgb(var(--brand-800))" stroke-width="7" stroke-linecap="round" />
        <g fill="none" stroke="rgb(var(--brand-600))" stroke-width="5" stroke-linecap="round">
            <path d="M330 222c-30-20-70-18-96 6" />
            <path d="M330 222c-18-34-56-50-92-40" />
            <path d="M330 222c8-36 40-58 78-54" />
            <path d="M330 222c34-12 72 0 92 30" />
            <path d="M330 222c-4-36 10-70 40-86" />
        </g>
        {{-- Shrubs --}}
        <g fill="rgb(var(--brand-500))" opacity=".85">
            <ellipse cx="760" cy="424" rx="34" ry="16" />
            <ellipse cx="372" cy="424" rx="26" ry="12" />
            <ellipse cx="232" cy="426" rx="30" ry="12" />
        </g>
    </svg>
</div>
