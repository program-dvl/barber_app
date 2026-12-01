@php($feature = $page['props']['feature'])
<main id="main-content">
    <nav aria-label="Breadcrumb"><a href="/">Home</a> / <a href="/features">Features</a> / {{ $feature['label'] }}</nav>
    <h1>{{ $feature['title'] }}</h1><p>{{ $feature['description'] }}</p><p>{{ $feature['definition'] }}</p>
    <p><a href="{{ route('register') }}">Start your trial</a> · <a href="{{ route('marketing.product-tour') }}">See the product walkthrough</a> · <a href="{{ route('marketing.pricing') }}">Check pricing</a></p>
    <h2>How it works</h2><ol>@foreach($feature['workflow'] as $step)<li><h3>{{ $step['title'] }}</h3><p>{{ $step['body'] }}</p></li>@endforeach</ol>
    @if($evaluation = $page['props']['evaluation'] ?? null)
        <h2>{{ $evaluation['title'] }}</h2><p>{{ $evaluation['intro'] }}</p>
        <table><caption>{{ $evaluation['title'] }}</caption><thead><tr>@foreach($evaluation['columns'] as $column)<th scope="col">{{ $column }}</th>@endforeach</tr></thead><tbody>@foreach($evaluation['rows'] as $row)<tr><th scope="row">{{ $row[0] }}</th><td>{{ $row[1] }}</td><td>{{ $row[2] }}</td></tr>@endforeach</tbody></table>
        <p>{{ $evaluation['boundary'] }}</p><ul>@foreach($evaluation['links'] as $link)<li><a href="{{ $link['href'] }}">{{ $link['label'] }}</a></li>@endforeach</ul>
    @endif
    <h2>What you can do</h2><ul>@foreach($feature['proof'] as $item)<li>{{ $item }}</li>@endforeach</ul>
    <h2>Important limits</h2><ul>@foreach($feature['limitations'] as $item)<li>{{ $item }}</li>@endforeach</ul>
    @if(!empty($feature['walkthrough']))<h2>Try the complete workflow with fictional details</h2><ol>@foreach($feature['walkthrough'] as $step)<li><h3>{{ $step['title'] }}</h3><p>{{ $step['body'] }}</p></li>@endforeach</ol>@endif
    <h2>Questions before you start</h2>@foreach($feature['faqs'] as $faq)<h3>{{ $faq['question'] }}</h3><p>{{ $faq['answer'] }}</p>@endforeach
    <h2>Related reading</h2><ul>@foreach($page['props']['reading'] as $item)<li><a href="{{ $item['href'] }}">{{ $item['title'] }}</a></li>@endforeach</ul>
</main>
