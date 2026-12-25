<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>{{ $doc['title'] }}</title>
    <style>
        {!! $fontCss !!}
        @include('work.contracts.partials.document-style')
        @if($edit ?? false)
        [contenteditable] { white-space: pre-wrap; outline: none; cursor: text; border-radius: 3px; }
        [contenteditable]:hover { background: rgba(201, 160, 97, .14); }
        [contenteditable]:focus { background: rgba(201, 160, 97, .22); box-shadow: 0 0 0 1px #c9a061; }
        [data-t]:empty, [data-h]:empty { display: inline-block; min-width: 8em; }
        [data-h]:empty::before { content: 'عنوان (اختياري)'; opacity: .45; }
        .f { font-weight: 700; color: #6e5120; border-bottom: 1px dashed #c9a061; }
        .end .f { font-size: inherit; }
        .f:empty { display: inline-block; min-width: 7em; vertical-align: bottom; }
        .f:empty::before { content: '....................'; font-weight: 400; }
        input.f { font: inherit; font-weight: 700; border-width: 0 0 1px; background: transparent; padding: 0; max-width: 100%; }
        .hero [contenteditable] { display: inline-block; min-width: 8em; }
        .tools { display: flex; flex-wrap: wrap; gap: 6px; justify-content: flex-end; padding: 0 10px 8px; }
        .tools button, .add { font: inherit; font-size: 9.5pt; min-height: 32px; padding: 0 12px; border: 1px solid #c9a061; border-radius: 6px; background: #fff; color: #6e5120; cursor: pointer; }
        .tools button:disabled { opacity: .4; cursor: default; }
        .add { display: block; width: 100%; margin-bottom: 10px; border-style: dashed; }
        @media (max-width: 600px) { body { padding: 8px; font-size: 10pt; } .body { padding: 7px 8px; } table.page { table-layout: fixed; width: 100%; } table.row, table.row tbody, table.row tr, table.row td { display: block; box-sizing: border-box; } table.row td.k { width: auto; } }
        @endif
    </style>
</head>
<body>
<table class="page">
    <tbody><tr><td>
        <div class="hero">
            @if($cover)<img class="cover" src="{{ $cover }}" alt="">@elseif($logo)<img class="logo" src="{{ $logo }}" alt="">@endif
            @php
                $edit = $edit ?? false;
                $field = fn (string $key) => $edit ? '<span data-doc="'.$key.'" contenteditable="plaintext-only">'.e($doc[$key]).'</span>' : e($doc[$key]);
            @endphp
            <div class="basmala">{!! $field('basmala') !!}</div>
            <h1>{!! $field('title') !!}</h1>
            <div class="bar"></div>
        </div>
        @foreach($sections as $s => $section)
            <div class="card">
                @if($edit)<h2 data-s="{{ $s }}"><span data-h contenteditable="plaintext-only">{{ $section['heading'] }}</span></h2>
                @elseif($section['heading'] !== '')<h2>{{ $section['heading'] }}</h2>@endif
                <div class="body">
                    @foreach($section['lines'] as $line)
                        @php $at = $edit ? ' data-s="'.$s.'" data-i="'.$line['i'].'"' : ''; @endphp
                        @if($line['type'] === 'row')
                            <table class="row"{!! $at !!}><tr>@foreach($line['cells'] as [$label, $value])<td class="k">{!! $label !!}</td><td>{!! $value !!}</td>@endforeach</tr></table>
                        @elseif($line['type'] === 'sub')
                            <h3{!! $at !!}>{!! $line['html'] !!}</h3>
                        @elseif($line['type'] === 'item')
                            <p class="item"{!! $at !!}><span class="n">{{ $line['n'] }}</span>{!! $line['html'] !!}</p>
                        @else
                            <p{!! $at !!}>{!! $line['html'] !!}</p>
                        @endif
                    @endforeach
                </div>
                @if($edit)
                    <div class="tools">
                        <button type="button" data-act="line" data-s="{{ $s }}">إضافة سطر</button>
                        <button type="button" data-act="up" data-s="{{ $s }}" @disabled($loop->first)>نقل لأعلى</button>
                        <button type="button" data-act="down" data-s="{{ $s }}" @disabled($loop->last)>نقل لأسفل</button>
                        <button type="button" data-act="del" data-s="{{ $s }}">حذف البند</button>
                    </div>
                @endif
            </div>
        @endforeach
        @if($edit)<button type="button" class="add" data-act="add">إضافة بند</button>@endif
            <table class="end" width="100%"><tr><td>{!! $company !!}</td></tr></table>
        <table class="sign"><tr><td><span>{!! $field('sign_first') !!}</span></td><td><span>{!! $field('sign_second') !!}</span></td></tr></table>
    </td></tr></tbody>
</table>
</body>
</html>
