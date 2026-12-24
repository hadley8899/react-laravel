<div class="sample">
<div class="tabs" role="group" aria-label="Language">@foreach (array_keys(\App\Services\PublicApi\CodeSamples::for($endpoint)) as $language)<button type="button" data-lang="{{ $language }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">{{ $language }}</button>@endforeach</div>
@foreach (\App\Services\PublicApi\CodeSamples::for($endpoint) as $language => $code)<pre tabindex="0" data-lang="{{ $language }}" @if (! $loop->first) hidden @endif><code>{{ $code }}</code></pre>@endforeach
</div>
