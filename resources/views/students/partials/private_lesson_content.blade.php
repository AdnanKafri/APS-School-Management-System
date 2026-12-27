<article class="sl-publication">
    <h3>{{ $content->name_addition }}</h3>
    @if (app(\App\Services\LessonContentFeature::class)->enabled())
        @if (filled($content->note))<div class="slc-teacher-note">{{ $content->note }}</div>@endif
        <ul class="sl-files">
            @foreach ($content->privateAttachments as $attachment)
                @php
                    $mime = $attachment->mime_type ?? '';
                    $extension = strtolower(pathinfo($attachment->original_name, PATHINFO_EXTENSION));
                    $kind = null;
                    if (app(\App\Services\LessonContentFileTypes::class)->inline($mime, $attachment->original_name)) {
                        if (preg_match('~^(image/(jpeg|png|gif|webp)|audio/(mpeg|ogg|wav|mp4)|video/(mp4|webm))$~', $mime)) {
                            $kind = explode('/', $mime)[0];
                        } elseif ($mime === 'application/pdf') {
                            $kind = 'pdf';
                        }
                    }
                    $view = $kind ? route('lesson_content.download', [$attachment->id,'view']) : null;
                @endphp
                <li data-kind="{{ $kind }}" data-type="{{ $extension }}">
                    <div class="sl-info">
                        <span class="sl-type">{{ strtoupper(substr($extension,0,6)) ?: 'ملف' }}
                            @if ($kind === 'image' && ($attachment->size_bytes ?? PHP_INT_MAX) <= 2097152)
                                <img src="{{ $view }}" alt="" loading="lazy" decoding="async">
                            @endif
                        </span>
                        <div>
                            <bdi dir="auto">{{ $attachment->original_name }}</bdi>
                            @if (isset($attachment->size_bytes))
                                <small dir="ltr">{{ $attachment->size_bytes >= 1048576 ? round($attachment->size_bytes / 1048576, 1).' MB' : ceil($attachment->size_bytes / 1024).' KB' }}</small>
                            @endif
                        </div>
                    </div>
                    <div class="sl-actions">
                        @if ($view)<a class="sl-preview" href="{{ $view }}" target="_blank" rel="noopener">معاينة</a>@endif
                        <a class="sl-download" href="{{ route('lesson_content.download',[$attachment->id,'download']) }}" download>تنزيل</a>
                    </div>
                </li>
            @endforeach
        </ul>
        @if ($content->addition_link)<a class="slc-content-action" href="{{ $content->addition_link }}" target="_blank" rel="noopener">الرابط الخارجي</a>@endif
    @else
        <p>المحتوى غير متاح حالياً.</p>
    @endif
</article>
