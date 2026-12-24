@php
    use App\Services\PublicApi\CodeSamples;
    // Reference text is ours, not a customer's. Only `code` is marked up, after escaping.
    $text = fn (string $value) => new \Illuminate\Support\HtmlString(preg_replace('/`([^`]+)`/', '<code>$1</code>', e($value)));
    $name = config('app.name');
    $app = config('app.frontend_url');
    $support = config('public_api.support_email');
    $abilities = [
        'customers:read' => 'Look up a customer.',
        'customers:write' => 'Add and update customers.',
    ];
    $account = $groups[0]['endpoints'][0];
@endphp
<!doctype html>
<html lang="en-GB">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $name }} API documentation</title>
<meta name="description" content="How to connect your own software to {{ $name }}. Quick start, examples, errors and limits.">
<link rel="canonical" href="{{ $url }}/">
<meta name="theme-color" content="#17324d">
<style>
/* Change the look here. */
:root{--deep:#17324d;--mid:#1565c0;--pop:#f59e0b;--tint:#e8f1fb;--ink:#1b1f24;--soft:#4b5563;--line:#d5dde6}
*{box-sizing:border-box}
html{scroll-behavior:smooth;scroll-padding-top:20px}
body{margin:0;background:#fff;color:var(--ink);font:17px/1.6 system-ui,sans-serif}
h1,h2,h3,.logo{font-family:system-ui,sans-serif;line-height:1.12;text-wrap:balance}
h1{font-size:clamp(2.2rem,5vw,3.4rem);margin:0 0 14px;color:var(--deep)}
h2{font-size:2rem;margin:0 0 14px;color:var(--deep)}
h3{font-size:1.4rem;margin:0 0 10px}
h4{font-size:1rem;margin:22px 0 6px}
p,li{max-width:66ch}p{margin:0 0 14px}
a{color:var(--mid);text-underline-offset:3px}
:focus-visible{outline:3px solid var(--pop);outline-offset:3px}
code{font:.88em/1.5 ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;background:var(--tint);padding:.1em .35em;border-radius:5px;overflow-wrap:anywhere}
pre{margin:0;background:var(--deep);color:#eaf2fb;padding:18px;border-radius:12px;overflow-x:auto;max-height:560px}
pre code{background:none;padding:0;font-size:.84rem;overflow-wrap:normal}
.skip{position:absolute;left:-999px}.skip:focus{left:12px;top:12px;background:#fff;padding:10px;z-index:9}
header{border-bottom:1px solid var(--line)}
header div{display:flex;align-items:center;gap:22px;min-height:70px;padding:0 24px}
.logo{display:flex;align-items:center;gap:10px;font-size:1.4rem;font-weight:800;color:var(--deep);text-decoration:none;margin-right:auto}
.page{display:grid;grid-template-columns:270px minmax(0,1fr);max-width:1440px}
.side{position:sticky;top:0;align-self:start;max-height:100vh;overflow:auto;padding:30px 24px;border-right:1px solid var(--line);font-size:.96rem}
.side a{display:block;padding:4px 0;color:var(--ink);text-decoration:none}.side a:hover{color:var(--mid);text-decoration:underline}
.side b{display:block;margin:18px 0 4px;color:var(--deep)}
main{padding:44px clamp(20px,4vw,64px) 80px;min-width:0}
main>section{padding-bottom:44px;margin-bottom:44px;border-bottom:1px solid var(--line)}
.endpoint{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:20px 44px;padding-top:34px;margin-top:34px;border-top:1px solid var(--line)}
.address{display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin-bottom:14px}
.method{background:var(--mid);color:#fff;border-radius:6px;padding:2px 9px;font-weight:600;font-size:.85rem}
dl{margin:0}dl>div{border-top:1px solid var(--line);padding:10px 0}dt span{color:var(--soft);font-size:.92rem}dd{margin:3px 0 0;font-size:.97rem}
.needed{color:#9a3412!important;font-weight:600}
.tabs{display:flex;gap:6px;margin-bottom:8px}
.tabs button{font:600 .9rem system-ui,sans-serif;border:1px solid var(--line);background:#fff;color:var(--ink);border-radius:99px;padding:5px 14px;cursor:pointer}
.tabs button[aria-pressed=true]{background:var(--tint);border-color:var(--mid);color:var(--deep)}
.sample{margin-bottom:18px}.sample h4{margin-top:0}
.scroll{overflow-x:auto}table{border-collapse:collapse;width:100%;font-size:.96rem}th,td{text-align:left;padding:9px 14px 9px 0;border-bottom:1px solid var(--line);vertical-align:top}
.jump{display:none}
@media(max-width:1180px){.endpoint{grid-template-columns:minmax(0,1fr)}}
@media(max-width:860px){.page{display:block}.side{display:none}.jump{display:block;margin-bottom:30px}.jump summary{cursor:pointer;font-weight:600}.jump a{display:block;padding:7px 0}header div{gap:14px;padding:0 20px}header .hide{display:none}}
@media(prefers-reduced-motion:reduce){html{scroll-behavior:auto}}
</style>
</head>
<body>
<a class="skip" href="#main">Skip to content</a>
<header><div>
<a class="logo" href="{{ $app }}">{{ $name }}</a>
<a class="hide" href="/openapi.json">OpenAPI file</a><a href="{{ $app }}/api-keys">Get an API key</a>
</div></header>
@php
    $contents = function () use ($groups) {
        $start = ['start' => 'Quick start', 'keys' => 'API keys', 'requests' => 'Requests and responses'];
        $html = collect($start)->map(fn ($title, $id) => '<a href="#'.$id.'">'.e($title).'</a>')->implode('');
        foreach ($groups as $group) {
            $html .= '<b>'.e($group['title']).'</b>'.collect($group['endpoints'])->map(fn ($item) => '<a href="#'.$item['id'].'">'.e($item['title']).'</a>')->implode('');
        }

        return new \Illuminate\Support\HtmlString($html.'<b>Reference</b><a href="#errors">Errors</a><a href="#limits">Limits</a><a href="#changes">Changes to the API</a><a href="#help">Get help</a>');
    };
@endphp
<div class="page">
<nav class="side" aria-label="Contents">{{ $contents() }}</nav>
<main id="main">
<h1>{{ $name }} API</h1>
<p>Connect your own software to {{ $name }}.</p>
<details class="jump"><summary>Contents</summary><nav aria-label="Page contents">{{ $contents() }}</nav></details>

<section id="start">
<h2>Quick start</h2>
<ol>
<li>In {{ $name }}, open <a href="{{ $app }}/api-keys">API keys</a> and create one. Choose only what it needs to do. If you cannot see API keys, ask your account’s Admin.</li>
<li>Copy the key straight away. It is only shown once.</li>
<li>Check it works:</li>
</ol>
@include('public-api.samples', ['endpoint' => $account])
<p>You should see your business name. Next, <a href="#save-customer">add a customer</a>.</p>
</section>

<section id="keys">
<h2>API keys</h2>
<p>Send your key with every request, in the <code>Authorization</code> header:</p>
<pre tabindex="0"><code>Authorization: Bearer YOUR_KEY</code></pre>
<p style="margin-top:14px">If your software cannot set that header, use <code>X-Api-Key: YOUR_KEY</code> instead.</p>
<p>A key belongs to one business and to the person who made it. It can never do more than that person can, and it stops working while their account is not active. Each key has one or more abilities:</p>
<dl>@foreach ($abilities as $ability => $about)<div><dt><code>{{ $ability }}</code></dt><dd>{{ $about }}</dd></div>@endforeach</dl>
<h4>Keep keys safe</h4>
<p>Keep a key on your server. Never put it in a web page, a mobile app or a public code repository. If one gets out, delete it in the app: it stops working at once. Use a different key for each system, so you can replace one without breaking the others.</p>
</section>

<section id="requests">
<h2>Requests and responses</h2>
<p>The address is <code>{{ $url }}/v1</code>. Requests and responses are JSON over HTTPS.</p>
<ul>
<li><b>Dates</b> are ISO 8601 with a time zone, such as <code>2026-12-01T16:20:00Z</code>. A date alone, such as <code>2026-12-01</code>, is midnight UTC. We always reply in UTC.</li>
<li><b>Unknown details are refused</b>, so a spelling mistake gives an error instead of being ignored.</li>
<li><b>Sending something twice is safe.</b> The same details update the same record. If a request times out, send it again.</li>
<li><b>Every response has an ID</b> in the <code>X-Request-Id</code> header. Errors have it in the body too. Send it to us if you need help.</li>
</ul>
</section>

@foreach ($groups as $group)
<section id="{{ $group['id'] }}">
<h2>{{ $group['title'] }}</h2>
<p>{{ $group['intro'] }}</p>
@foreach ($group['endpoints'] as $endpoint)
<article class="endpoint" id="{{ $endpoint['id'] }}">
<div>
<h3>{{ $endpoint['title'] }}</h3>
<div class="address"><span class="method">{{ $endpoint['method'] }}</span><code>{{ $endpoint['path'] }}</code></div>
@foreach ($endpoint['about'] as $line)<p>{{ $text($line) }}</p>@endforeach
<p>@if ($endpoint['ability'])The key needs <code>{{ $endpoint['ability'] }}</code>.@else Works with any key.@endif</p>
@if ($endpoint['details'])
<h4>Details to send</h4>
<dl>@foreach (array_slice($endpoint['details'], 0, $endpoint['show_details'] ?? null) as [$name, $type, $required, $about])<div><dt><code>{{ $name }}</code> <span>{{ $type }}</span>@if ($required) <span class="needed">required</span>@endif</dt><dd>{{ $text($about) }}</dd></div>@endforeach</dl>
@endif
@foreach ($endpoint['notes'] as $line)<p style="margin-top:14px">{{ $text($line) }}</p>@endforeach
</div>
<div>
@include('public-api.samples', ['endpoint' => $endpoint])
<div class="sample"><h4>Response: {{ $endpoint['status'] }}</h4><pre tabindex="0"><code>{{ CodeSamples::json($endpoint['response']) }}</code></pre></div>
</div>
</article>
@endforeach
</section>
@endforeach

<section id="errors">
<h2>Errors</h2>
<p>An error has a status of 400 or more and always looks like this. Check <code>code</code> in your program: the wording of <code>message</code> can change.</p>
<pre tabindex="0"><code>{{ CodeSamples::json(['error' => ['code' => 'invalid_request', 'message' => 'Some of the details are missing or wrong. See "fields".', 'fields' => ['email' => ['The email field must be a valid email address.']]], 'request_id' => 'req_01kbq3v8m2t5x7z9a1c3e5g7j9']) }}</code></pre>
<p style="margin-top:14px">Try again later for 429, 500 and 503, and when there was no answer, waiting longer each time. Do not repeat other errors without changing the request.</p>
<div class="scroll"><table><thead><tr><th scope="col">Status</th><th scope="col">Code</th><th scope="col">What it means</th></tr></thead><tbody>
@foreach ($errors as [$status, $code, $about])<tr><td>{{ $status }}</td><td><code>{{ $code }}</code></td><td>{{ $about }}</td></tr>@endforeach
</tbody></table></div>
</section>

<section id="limits">
<h2>Limits</h2>
<ul>
<li>{{ config('public_api.requests_per_minute') }} requests a minute for each key. A batch counts as one request.</li>
<li>{{ config('public_api.batch_size') }} items in a batch.</li>
</ul>
<p>Every response includes <code>X-RateLimit-Limit</code> and <code>X-RateLimit-Remaining</code>. After too many requests, <code>Retry-After</code> says how many seconds to wait.</p>
</section>

<section id="changes">
<h2>Changes to the API</h2>
<p>We may add new addresses, new optional details, new details in responses and new error codes to version 1, so ignore anything you do not recognise. We will not remove or rename anything, or change what it means. If we ever need to, it will be a new version with its own address, and we will give you notice before the old one stops.</p>
</section>

<section id="help">
<h2>Get help</h2>
<p>Email <a href="mailto:{{ $support }}">{{ $support }}</a> with the request ID and what you expected to happen. Never send us your API key.</p>
<p>To use the API in Postman or to generate code, import the <a href="/openapi.json">OpenAPI file</a>.</p>
</section>
</main>
</div>
<script>
document.addEventListener('click', event => {
  const button = event.target.closest('.tabs button');
  if (!button) return;
  const top = button.getBoundingClientRect().top;
  document.querySelectorAll('.tabs button').forEach(item => item.setAttribute('aria-pressed', item.dataset.lang === button.dataset.lang));
  document.querySelectorAll('pre[data-lang]').forEach(item => { item.hidden = item.dataset.lang !== button.dataset.lang; });
  window.scrollBy({top: button.getBoundingClientRect().top - top, behavior: 'instant'});
});
</script>
</body>
</html>
