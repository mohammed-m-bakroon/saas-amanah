{!! '<'.'?xml version="1.0" encoding="UTF-8"?>' !!}
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
    <url>
        <loc>{{ $tenant->url() }}</loc>
        <changefreq>daily</changefreq>
        <priority>1.0</priority>
    </url>
    @foreach ([route('tenant.privacy'), route('tenant.terms')] as $page)
        <url>
            <loc>{{ $page }}</loc>
            <changefreq>yearly</changefreq>
        </url>
    @endforeach
    @foreach ($campaigns as $campaign)
        <url>
            <loc>{{ route('tenant.donate', $campaign) }}</loc>
            <lastmod>{{ $campaign->updated_at?->toAtomString() }}</lastmod>
            <changefreq>{{ $campaign->isOpenForDonations() ? 'daily' : 'monthly' }}</changefreq>
        </url>
    @endforeach
</urlset>
