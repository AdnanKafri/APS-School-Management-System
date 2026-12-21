@extends('admin.gradebook.layout')

@section('gradebook-style')
    <link rel="stylesheet" href="{{ asset('assets/admin/css/gradebook-class-report.css') }}?v=4">
@endsection

@section('gradebook-content')
@php
    $t = function ($key) {return __('gradebook_report.'.$key);};
    $r = $report;
    $s = $r['summary'];
    $number = function ($value) {return $value === null ? '—' : rtrim(rtrim(number_format($value, 4, '.', ''), '0'), '.');};
    $percent = function ($value) {return $value === null ? '—' : number_format($value, 2, '.', '').'%';};
    $coverage = function ($a) {return $a['recorded'].' / '.$a['expected'];};
@endphp
<div class="gbr" data-gbr>
    @include('admin.gradebook.partials.breadcrumbs', ['items'=>[
        ['label'=>__('gradebook_ui.review'),'url'=>route('admin.gradebook.view_options')],
        ['label'=>$r['class']->name,'url'=>route('admin.gradebook.view_rooms',$r['class']->id)],
        ['label'=>$t('title')],
    ]])
    @php
        $excel = route('admin.gradebook.class_reports.excel',$r['class']->id);
        $tabs = ['overview'=>'overview','section'=>'open_section','stats'=>'export_stats','comparison'=>'section_compare','ranking'=>'ranking'];
        $rate = function ($a) {return $a['expected'] ? 100*$a['recorded']/$a['expected'] : null;};
    @endphp
    <header class="gbr-head">
        <div><h1>{{ $r['class']->name }}</h1><span>{{ $r['year']->name }} · {{ $r['term']->term }}</span></div>
        <a class="gbr-download" href="{{ $excel }}">{{ $t('export_full') }} · Excel</a>
    </header>
    @if(!$r['sections'])
        <p>{{ $t('no_sections') }}</p>
    @else
    <div class="gbr-tabs" role="tablist" aria-label="{{ $t('title') }}">
        @foreach($tabs as $tab=>$key)
            <button type="button" role="tab" id="tab-{{ $tab }}" aria-controls="panel-{{ $tab }}" aria-selected="{{ $loop->first?'true':'false' }}" tabindex="{{ $loop->first?0:-1 }}">{{ $t($key) }}</button>
        @endforeach
    </div>
    <section role="tabpanel" id="panel-overview" aria-labelledby="tab-overview" tabindex="0">
        <div class="gbr-metrics">
            @foreach(['students'=>count($r['people']),'sections'=>count($r['sections']),'subjects'=>$s['subjects'],'recorded'=>$s['recorded']] as $key=>$value)
                <div><span>{{ $t($key) }}</span><strong>{{ $value }}</strong></div>
            @endforeach
        </div>
        <div class="gbr-progress">
            <h2>{{ $t('coverage') }} <bdi>{{ $percent($rate($s)) }}</bdi></h2>
            <progress max="{{ max(1,$s['expected']) }}" value="{{ $s['recorded'] }}"></progress>
            <span>{{ $t('coverage_note') }} <bdi dir="ltr">{{ $coverage($s) }}</bdi></span>
            @if($s['unpublished'])<strong>{{ $t('unpublished') }}: {{ $s['unpublished'] }}</strong>@endif
        </div>
        @foreach(['ungraded','clarify','missing'] as $category)
            @if($s[$category])
                <details class="gbr-gaps">
                    <summary>{{ $t($category) }} · {{ $s[$category] }}</summary>
                    @foreach($r['sections'] as $section)
                        @if($section['summary'][$category])
                            <p><strong>{{ $section['name'] }}:</strong>
                                {{ $category === 'missing' ? $section['summary']['missing'] : implode('، ',$section[$category]) }}
                            </p>
                        @endif
                    @endforeach
                </details>
            @endif
        @endforeach
        @if($s['rejected'] || $r['issues'])
            <p>{{ $t('issues') }}: {{ max($s['rejected'],count($r['issues'])) }}</p>
        @endif
    </section>


    <section role="tabpanel" id="panel-section" aria-labelledby="tab-section" hidden>
        <form class="gbr-controls" action="{{ $excel }}" method="get">
            <input type="hidden" name="report" value="section">
            <label>{{ $t('section') }}<select name="room" data-grade-room>
                @foreach($r['sections'] as $section)<option value="{{ $section['id'] }}">{{ $section['name'] }}</option>@endforeach
            </select></label>
            <button class="gbr-download">{{ $t('export_section') }} · Excel</button>
        </form>
        @foreach($r['sections'] as $section)
            <div data-grade-panel="{{ $section['id'] }}" @unless($loop->first) hidden @endunless>
                @if(!$section['columns']) <p>{{ $t('no_grades') }}</p> @endif
                @if(!$section['roster']) <p>{{ $t('no_students') }}</p> @endif
                <div class="table-responsive" tabindex="0"><table class="table gbr-table gbr-grade-table">
                    <thead><tr><th scope="col">#</th><th scope="col">{{ $t('student') }}</th>
                        @foreach($section['columns'] as $item)
                            <th scope="col">{{ $item['subject'] }}<small>{{ $item['name'] }} {{ $item['maximum'] === null ? $t('unknown_max') : $t('from').' '.$number($item['maximum']) }}</small></th>
                        @endforeach
                    </tr></thead><tbody>
                    @foreach($section['roster'] as $i=>$id)
                        <tr><td>{{ $i+1 }}</td><th scope="row">{{ $r['people'][$id]['name'] }}</th>
                            @foreach($section['columns'] as $item)
                                @php $cell = $item['cells'][$id] ?? null; @endphp
                                <td class="{{ $cell && $cell['carried'] ? 'gbr-carried' : '' }} {{ $cell && $cell['unpublished'] ? 'gbr-unpublished' : '' }}">
                                    {{ $cell ? $number($cell['value']) : '' }}
                                    @if($cell && $cell['carried']) <small>{{ $t('carried') }}</small> @endif
                                    @if($cell && $cell['unpublished']) <small>{{ $t('unpublished') }}</small> @endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                    </tbody>
                </table></div>
            </div>
        @endforeach
    </section>
    <section role="tabpanel" id="panel-stats" aria-labelledby="tab-stats" data-gbr-stats hidden>
        @if($r['assessments'])
            <div class="gbr-controls">
                <label>{{ $t('sections') }}<select data-stat-room ><option value="">{{ $t('all_sections') }}</option>@foreach($r['sections'] as $section)<option value="{{ $section['id'] }}">{{ $section['name'] }}</option>@endforeach</select></label>
                <label>{{ $t('subject') }}<select data-stat-subject ><option value="">{{ $t('all_subjects') }}</option>@foreach($r['subjects'] as $id=>$summary)<option value="{{ $id }}">{{ $summary['name'] }}</option>@endforeach</select></label>
                <label>{{ $t('assessment') }}<select data-stat-assessment><option value="">{{ $t('all_types') }}</option>@foreach(array_unique(array_column($r['assessments'],'name')) as $name)<option>{{ $name }}</option>@endforeach</select></label>
                <label>{{ $t('type') }}<select data-stat-type ><option value="">{{ $t('all_types') }}</option>@foreach(array_unique(array_column($r['assessments'],'type')) as $type)<option value="{{ $type }}">{{ $t($type) }}</option>@endforeach</select></label>
                <a class="gbr-download" href="{{ $excel }}?report=stats">{{ $t('export_stats') }} · Excel</a>
            </div>
            <div class="table-responsive" tabindex="0">
                <table class="table gbr-table">
                    <thead><tr>@foreach(['assessment','sections','maximum','high','low','average','percent','coverage_label','top'] as $key)<th scope="col">{{ $t($key) }}</th>@endforeach</tr></thead>
                    <tbody>
                        @foreach($r['assessments'] as $item)
                            @include('admin.gradebook.partials.class_report_stat', ['item'=>$item,'roomFilter'=>'','rooms'=>$item['rooms']])
                        @endforeach
                        @foreach($r['sections'] as $section)
                            @foreach($section['columns'] as $item)
                                @include('admin.gradebook.partials.class_report_stat', ['item'=>$item,'roomFilter'=>$section['id'],'rooms'=>[$section['id']]])
                            @endforeach
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="gbr-empty" data-stat-empty hidden>{{ $t('no_match') }}</p>
            <details class="gbr-gaps">
                <summary>{{ $t('subjects') }}</summary>
                <div class="table-responsive" tabindex="0"><table class="table gbr-table">
                    <thead><tr>@foreach(['subject','groups','recorded','scored','earned','maximum','percent'] as $key)<th scope="col">{{ $t($key) }}</th>@endforeach</tr></thead>
                    <tbody>@foreach($r['subjects'] as $subject)
                        <tr><th scope="row">{{ $subject['name'] }}</th><td>{{ $subject['groups'] }}</td>
                            <td>{{ $subject['recorded'] }}</td><td>{{ $subject['scored'] }}</td>
                            <td>{{ $number($subject['maximum'] ? $subject['earned'] : null) }}</td><td>{{ $number($subject['maximum'] ?: null) }}</td>
                            <td>{{ $percent($subject['maximum'] ? 100*$subject['earned']/$subject['maximum'] : null) }}</td></tr>
                    @endforeach</tbody>
                </table></div>
            </details>
        @else
            <p class="gbr-empty">{{ $t('no_grades') }}</p>
        @endif
    </section>


    <section role="tabpanel" id="panel-comparison" aria-labelledby="tab-comparison" hidden>
        <div class="gbr-controls"><h2>{{ $t('section_compare') }}</h2><a class="gbr-download" href="{{ $excel }}?report=comparison">{{ $t('export_comparison') }} · Excel</a></div>
            <div class="table-responsive" tabindex="0">
                <table class="table gbr-table">
                    <thead><tr>@foreach(['sections','students','subjects','occurrences','recorded','coverage','ungraded','clarify'] as $key)<th scope="col">{{ $t($key) }}</th>@endforeach</tr></thead>
                    <tbody>
                    @foreach($r['sections'] as $section)
                        <tr>
                            <th scope="row">{{ $section['name'] }}</th>
                            <td>{{ count($section['roster']) }}</td>
                            @foreach(['subjects','occurrences','recorded'] as $key)<td>{{ $section['summary'][$key] }}</td>@endforeach
                            <td><progress max="{{ max(1,$section['summary']['expected']) }}" value="{{ $section['summary']['recorded'] }}"></progress><bdi dir="ltr">{{ $coverage($section['summary']) }}</bdi></td><td>{{ $section['summary']['ungraded'] }}</td><td>{{ $section['summary']['clarify'] }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>

        <h2>{{ $t('comparable') }}</h2>
        @if($r['comparisons'])
        <div class="table-responsive" tabindex="0"><table class="gbr-table">
            <thead><tr><th>{{ $t('assessment') }}</th><th>{{ $t('maximum') }}</th>
                @foreach($r['sections'] as $section)<th>{{ $section['name'] }}</th>@endforeach
            </tr></thead>
            <tbody>@foreach($r['comparisons'] as $key=>$rooms)
                @php $a = $r['assessments'][$key]; @endphp
                <tr><th scope="row">{{ $a['subject'] }} · {{ $a['name'] }}</th><td>{{ $number($a['maximum']) }}</td>
                @foreach($r['sections'] as $id=>$section)<td>{{ $number($rooms[$id]['mean'] ?? null) }}</td>@endforeach</tr>
            @endforeach</tbody>
        </table></div>
        @else <p>{{ $t('no_comparison') }}</p> @endif
    </section>
    <section role="tabpanel" id="panel-ranking" aria-labelledby="tab-ranking" data-gbr-rank hidden>
        @if($r['people'])
            <form class="gbr-controls" action="{{ $excel }}" method="get">
                <input type="hidden" name="report" value="ranking">
                <label>{{ $t('rank_type') }}<select name="type">
                    @foreach(['overall'=>'overall','subject'=>'subject_rank','assessment'=>'assessment_rank'] as $value=>$label)
                        <option value="{{ $value }}">{{ $t($label) }}</option>
                    @endforeach
                </select></label>
                <label>{{ $t('rank_context') }}<select data-rank-room name="room"><option value="class">{{ $t('classwide') }}</option><option value="each">{{ $t('independent') }}</option>@foreach($r['sections'] as $section)<option value="{{ $section['id'] }}">{{ $section['name'] }}</option>@endforeach</select></label>
                <label>{{ $t('scope') }}<select data-rank-scope name="scope"><option value="all">{{ $t('all') }}</option><option value="academic">{{ $t('academic') }}</option></select></label>
                <label>{{ $t('method') }}<select data-rank-method name="method"><option value="weighted">{{ $t('weighted') }}</option><option value="equal">{{ $t('equal') }}</option></select></label>
                <label hidden><span data-item-label></span><select name="item" disabled></select></label>
                <label>{{ $t('limit') }}<select name="limit">
                    @foreach(['all'=>'all_students',3=>'top3',5=>'top5',10=>'top10'] as $value=>$label)
                        <option value="{{ $value }}">{{ $t($label) }}</option>
                    @endforeach
                </select></label>
                <button class="gbr-download">{{ $t('export_ranking') }} · Excel</button>
            </form>
            <div class="gbr-controls">
                <label hidden>{{ $t('preview') }}<select data-preview></select></label>
                <a href="{{ $excel }}?report=rankings">{{ $t('export_rankings') }} · Excel</a>
            </div>
            <p>{{ $t('rank_note') }} <span hidden data-separate>{{ $t('separate') }}</span></p>
            @if($r['excludedNames'])<p data-exclusions hidden>{{ $t('exclusions') }} {{ implode('، ',$r['excludedNames']) }}</p>@endif
            <div class="table-responsive" tabindex="0"><table class="table gbr-table">
                <thead><tr>@foreach(['rank','student','sections','earned','maximum','percent','coverage_label'] as $key)<th scope="col">{{ $t($key) }}</th>@endforeach</tr></thead>
                <tbody data-rank-rows>
                </tbody>
            </table></div>
            <p class="gbr-empty" data-rank-empty hidden>{{ $t('no_match') }}</p>
            <span class="sr-only" data-rank-live role="status"></span>
            @php
                $sets = $r['breakdowns'];
                foreach ($sets as &$categorySets) {
                    foreach ($categorySets as &$set) {
                        foreach ($set['lists'] as &$list) {
                            $list = array_map(function ($row) {
                                return [$row['id'],$row['rank'],$row['earned'],$row['maximum'],$row['percent'],
                                    $row['recorded'],$row['offered'],$row['scored']];
                            },$list);
                        }
                        unset($list);
                    }
                    unset($set);
                }
                unset($categorySets);
                $rankData = ['sets'=>$sets,'people'=>$r['people'],'labels'=>[
                    'subject'=>$t('subject'),'assessment'=>$t('assessment'),
                    'subjectAll'=>$t('all_subject_rank'),'assessmentAll'=>$t('all_assessments'),
                    'class'=>$t('classwide')],'rankings'=>$r['rankings'],'rooms'=>collect($r['sections'])->pluck('name','id'),'incomplete'=>$t('incomplete')];
            @endphp
            <script type="application/json" data-rank-data>@json($rankData)</script>
        @else <p>{{ $t('no_students') }}</p> @endif
    </section>

    @endif
</div>
<script src="{{ asset('assets/admin/js/gradebook-class-report.js') }}?v=4" defer></script>
@endsection
