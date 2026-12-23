<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>{{ $doc['title'] }}</title>
    <style>
        {!! $fontCss !!}
        @include('work.contracts.partials.document-style')
    </style>
</head>
<body>
<table class="page">
    <tfoot><tr><td>
        <table class="sign"><tr><td><span>{{ $doc['sign_first'] }}</span></td><td><span>{{ $doc['sign_second'] }}</span></td></tr></table>
    </td></tr></tfoot>
    <tbody><tr><td>
        <div class="hero">
            @if($cover)<img class="cover" src="{{ $cover }}" alt="">@elseif($logo)<img class="logo" src="{{ $logo }}" alt="">@endif
            <div class="basmala">{{ $doc['basmala'] }}</div>
            <h1>{{ $doc['title'] }}</h1>
            <div class="bar"></div>
        </div>
        @foreach($sections as $section)
            <div class="card">
                @if($section['heading'] !== '')<h2>{{ $section['heading'] }}</h2>@endif
                <div class="body">
                    @foreach($section['lines'] as $line)
                        @if($line['type'] === 'row')
                            <table class="row"><tr>@foreach($line['cells'] as [$label, $value])<td class="k">{{ $label }}</td><td>{!! $value !!}</td>@endforeach</tr></table>
                        @elseif($line['type'] === 'sub')
                            <h3>{!! $line['html'] !!}</h3>
                        @elseif($line['type'] === 'item')
                            <p class="item"><span class="n">{{ $line['n'] }}</span>{!! $line['html'] !!}</p>
                        @else
                            <p>{!! $line['html'] !!}</p>
                        @endif
                    @endforeach
                </div>
            </div>
        @endforeach
        @if($handshake)
            <table class="end" width="100%"><tr><td>{{ $doc['fields']['company_name'] }}</td><td width="45%"><img src="{{ $handshake }}" alt=""></td></tr></table>
        @endif
    </td></tr></tbody>
</table>
</body>
</html>
