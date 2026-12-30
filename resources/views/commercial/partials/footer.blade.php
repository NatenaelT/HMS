<footer class="cmfoot">
    <div class="cmfoot__in">
        <div class="cmfoot__brand">
            <strong>Betanor Hospitality</strong>
            <p>Hospitality ERP for hotels, restaurants and groups.</p>
        </div>
        <nav class="cmfoot__col" aria-label="Product">
            <h4>Product</h4>
            <a href="{{ route('commercial.page', 'features') }}">Features</a>
            <a href="{{ route('commercial.pricing') }}">Pricing</a>
            <a href="{{ route('commercial.page', 'demo') }}">Request a demo</a>
        </nav>
        <nav class="cmfoot__col" aria-label="Company">
            <h4>Company</h4>
            <a href="{{ route('commercial.page', 'about') }}">About us</a>
            <a href="{{ route('commercial.page', 'contact') }}">Contact</a>
            <a href="{{ route('commercial.page', 'faq') }}">FAQ</a>
        </nav>
        <nav class="cmfoot__col" aria-label="Legal">
            <h4>Legal</h4>
            <a href="{{ route('commercial.page', 'terms') }}">Terms &amp; conditions</a>
            <a href="{{ route('commercial.page', 'privacy') }}">Privacy policy</a>
        </nav>
    </div>
    <div class="cmfoot__note">© {{ date('Y') }} Betanor General Trading P.L.C. · Powered by Betanor Hospitality</div>
</footer>
