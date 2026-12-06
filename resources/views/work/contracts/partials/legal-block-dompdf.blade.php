@php
    $type = $block['type'] ?? 'paragraph';
    $text = (string) ($block['text'] ?? '');
    $render = $p ?? fn ($t) => $t;
@endphp
@if($type === 'divider')
    <div class="legal-divider"></div>
@elseif($type === 'heading')
    <div class="legal-heading">{{ $render($text) }}</div>
@elseif($type === 'bullet' || $type === 'numbered')
    {{-- خلية النص أولاً لتظهر العلامة على يمين البند (DomPDF يرتّب الخلايا من اليسار) --}}
    <table class="legal-item">
        <tr>
            <td class="legal-item-text">{{ $render($text) }}</td>
            <td class="legal-marker">{{ $type === 'numbered' ? (($block['marker'] ?? '').'.') : '•' }}</td>
        </tr>
    </table>
@else
    <div class="legal-p">{{ $render($text) }}</div>
@endif
