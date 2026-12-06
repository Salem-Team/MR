@php
    $type = $block['type'] ?? 'paragraph';
    $text = (string) ($block['text'] ?? '');
@endphp
@if($type === 'divider')
    <div class="legal-divider"></div>
@elseif($type === 'heading')
    <div class="legal-heading">{{ $text }}</div>
@elseif($type === 'bullet')
    <div class="legal-item">{{ $text }}</div>
@elseif($type === 'numbered')
    <div class="legal-num"><span class="marker">{{ $block['marker'] ?? '' }}.</span>{{ $text }}</div>
@else
    <div class="legal-p">{{ $text }}</div>
@endif
