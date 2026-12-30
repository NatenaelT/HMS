@php($lang = $locale ?? app()->getLocale())
<nav class="cmnav" aria-label="Commercial">
    <div class="cmnav__in">
        <a class="cmnav__brand" href="{{ route('commercial.home') }}">Betanor&nbsp;Hospitality</a>
        <button class="cmnav__toggle" type="button" data-cmnav-toggle aria-label="Menu" aria-expanded="false">☰</button>
        <div class="cmnav__links" data-cmnav-links>
            <a href="{{ route('commercial.home') }}">Home</a>
            <a href="{{ route('commercial.page', 'features') }}">Features</a>
            <a href="{{ route('commercial.pricing') }}">Pricing</a>
            <a href="{{ route('commercial.page', 'faq') }}">FAQ</a>
            <a href="{{ route('commercial.page', 'contact') }}">Contact</a>
            <a class="btn btn-ghost btn-sm" href="{{ route('login') }}">Log in</a>
            <a class="btn btn-accent btn-sm" href="{{ route('register') }}">Get started</a>
            <span class="cmnav__lang">
                <a @class(['is-on' => $lang === 'en']) href="?lang=en">EN</a>
                <a @class(['is-on' => $lang === 'am']) href="?lang=am">አማ</a>
            </span>
        </div>
    </div>
</nav>
