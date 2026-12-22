{{-- Home → About, in the layout staff choose (Admin → Home page → About): one wide card (the default) or the classic three columns. --}}
@include($homepage->section('about')['layout'] === 'classic' ? 'public._home-about-classic' : 'public._home-about-card')
