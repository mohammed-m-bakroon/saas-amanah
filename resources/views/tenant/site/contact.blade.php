@if ($site->hasContact())
    @php
        $networkNames = ['facebook' => 'Facebook', 'instagram' => 'Instagram', 'x' => 'X', 'youtube' => 'YouTube', 'tiktok' => 'TikTok', 'linkedin' => 'LinkedIn'];
        $address = $site->text('address');
        $item = 'flex min-h-11 items-center gap-3 text-lg text-foreground';
    @endphp
    <section aria-labelledby="contact-heading" class="scroll-mt-24 rounded-3xl border border-border/60 bg-card p-6 shadow-soft sm:p-10">
        <h2 id="contact-heading" class="text-2xl font-bold text-foreground sm:text-3xl">{{ __('Contact us') }}</h2>

        <ul class="mt-6 grid gap-x-10 gap-y-3 md:grid-cols-2">
            @if ($site->whatsappUrl())
                <li>
                    <a href="{{ $site->whatsappUrl() }}" class="{{ $item }} underline-offset-4 hover:underline">
                        <x-icon name="chat" class="size-6 text-muted-foreground" />
                        <span>{{ __('WhatsApp') }} <span class="text-muted-foreground" dir="ltr">+{{ $site->whatsapp() }}</span></span>
                    </a>
                </li>
            @endif
            @if ($site->phone())
                <li>
                    <a href="tel:{{ preg_replace('/[^0-9+]/', '', $site->phone()) }}" class="{{ $item }} underline-offset-4 hover:underline">
                        <x-icon name="phone" class="size-6 text-muted-foreground" />
                        <span dir="ltr">{{ $site->phone() }}</span>
                    </a>
                </li>
            @endif
            @if ($site->email())
                <li>
                    <a href="mailto:{{ $site->email() }}" class="{{ $item }} underline-offset-4 hover:underline">
                        <x-icon name="mail" class="size-6 text-muted-foreground" />
                        <span dir="ltr" class="break-all">{{ $site->email() }}</span>
                    </a>
                </li>
            @endif
            @if ($address !== '')
                <li class="{{ $item }}">
                    <x-icon name="map-pin" class="size-6 text-muted-foreground" />
                    <span>{{ $address }}</span>
                </li>
            @endif
        </ul>

        @if ($site->social() !== [])
            <ul class="mt-6 flex flex-wrap gap-3 border-t border-border pt-6" aria-label="{{ __('Social links') }}">
                @foreach ($site->social() as $network => $url)
                    <li>
                        <a href="{{ $url }}" rel="noopener noreferrer" class="inline-flex min-h-11 items-center rounded-full border border-input px-5 font-medium text-foreground transition-colors duration-150 hover:bg-muted">{{ $networkNames[$network] }}</a>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
@endif
