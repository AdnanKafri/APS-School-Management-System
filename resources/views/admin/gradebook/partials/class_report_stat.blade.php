<tr data-stat-row data-assessment="{{ $item['name'] }}" data-room="{{ $roomFilter }}" data-subject="{{ $item['lesson_id'] }}" data-type="{{ $item['type'] }}" @if($roomFilter) hidden @endif>
    <th scope="row">{{ $item['subject'] }}<small>{{ $item['name'] }} · {{ $t($item['type']) }}</small></th>
    <td>
        @foreach($rooms as $id)<span class="gbr-room">{{ $r['sections'][$id]['name'] }}</span>@endforeach
        @if(!$roomFilter && count($rooms)>1)<small>{{ $t('pooled') }}</small>@endif
    </td>
    @foreach([$item['maximum'],$item['stats']['high'],$item['stats']['low'],$item['stats']['mean']] as $value)
        <td><bdi>{{ $number($value) }}</bdi></td>
    @endforeach
    <td><bdi>{{ $percent($item['stats']['percent']) }}</bdi></td><td><bdi>{{ $coverage($item['stats']) }}</bdi></td>
    <td>
        <details class="gbr-top">
            <summary>{{ count($item['stats']['top']) }} {{ $t('students') }}</summary>
            <ul>@foreach($item['stats']['top'] as $id)
                <li>{{ $r['people'][$id]['name'] }} · {{ $r['sections'][$r['people'][$id]['room']]['name'] }}</li>
            @endforeach</ul>
        </details>
    </td>
</tr>
