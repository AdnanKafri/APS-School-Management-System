<?php

namespace App\Services\Gradebook;

final class ClassReportStatistics
{
    public function summarize(array $report, array $cells): array
    {
        $pool = $subjects = [];
        $totals = ['recorded'=>0,'expected'=>0,'unpublished'=>0,'carried'=>0,'zeros'=>0,'rejected'=>0,'empty'=>0,'clarify'=>0,'ungraded'=>0,'missing'=>0,'occurrences'=>0];
        foreach ($report['sections'] as &$section) {
            $section['summary'] = array_fill_keys(array_keys($totals),0);
            $section['summary']['empty'] = count($section['empty']);
            foreach (['clarify','ungraded'] as $category) $section['summary'][$category] = count($section[$category]);
            $section['summary']['rejected'] = $section['rejected'];
            $section['summary']['occurrences'] = count($section['columns']);
            foreach ($section['columns'] as &$column) {
                $count = count($section['roster']);
                $column['stats'] = $this->assessment($column['cells'],$column['maximum'],$count);
                foreach (['recorded','expected','unpublished','carried','zeros'] as $key) {
                    $section['summary'][$key] += $column['stats'][$key];
                }
                $key = $column['identity'];
                if (!isset($pool[$key])) {
                    $pool[$key] = ['name'=>$column['name'],'subject'=>$column['subject'],'lesson_id'=>$column['lesson_id'],
                        'type'=>$column['type'],'maximum'=>$column['maximum'],'expected'=>0,'rooms'=>[],'cells'=>[]];
                }
                $pool[$key]['rooms'][] = $section['id'];
                $pool[$key]['expected'] += $count;
                $pool[$key]['cells'] += $column['cells'];
                $subjects[$column['lesson_id']][$key] = $column['subject'];
            }
            unset($column);
            $section['summary']['missing'] = $section['summary']['expected'] - $section['summary']['recorded'];
            $section['summary']['subjects'] = count(array_unique(array_column($section['columns'],'lesson_id')));
            foreach ($totals as $key=>$unused) $totals[$key] += $section['summary'][$key];
        }
        unset($section);
        $report['summary'] = $totals + ['subjects'=>count($subjects),'groups'=>count($pool)];
        $report['assessments'] = [];
        $report['subjects'] = [];
        foreach ($pool as $key=>$item) {
            $stats = $this->assessment($item['cells'],$item['maximum'],$item['expected']);
            $subject = $item['lesson_id'];
            $summary = $report['subjects'][$subject] ?? ['name'=>$item['subject'],'groups'=>0,'recorded'=>0,'earned'=>0,'maximum'=>0,'scored'=>0];
            $summary['groups']++;
            $summary['recorded'] += $stats['recorded'];
            if ($item['maximum'] !== null) {
                $summary['earned'] += array_sum(array_column($item['cells'],'value'));
                $summary['maximum'] += $item['maximum'] * $stats['recorded'];
                $summary['scored'] += $stats['recorded'];
            }
            $report['subjects'][$subject] = $summary;
            unset($item['cells']);
            $report['assessments'][$key] = $item + ['stats'=>$stats];
        }
        // A pre-release Laravel config cache will not yet contain this new,
        // report-only policy. Use the reviewed file rather than an empty map.
        $policy = config('gradebook_reports');
        if ($policy === null) $policy = require config_path('gradebook_reports.php');
        $excluded = $policy['supplementary'][$report['class']->id] ?? [];
        $report['excluded'] = $excluded;
        $report['rankings'] = [];
        foreach (['all','academic'] as $scope) {
            $rows = [];
            foreach ($report['people'] as $id=>$person) {
                $columns = $report['sections'][$person['room']]['columns'];
                $inScope = function ($column) use ($scope,$excluded) {
                    return $scope === 'all' || !in_array((int)($column['lesson_id'] ?? $column['subject']),$excluded,true);
                };
                $offered = count(array_filter($columns,$inScope));
                $subjects = [];
                $scored = 0;
                $recorded = 0;
                foreach (array_filter($cells[$id] ?? [],$inScope) as $cell) {
                    $recorded++;
                    if ($cell['maximum'] === null) continue;
                    $subject = $cell['subject'];
                    $subjects[$subject] = $subjects[$subject] ?? [0,0];
                    $subjects[$subject][0] += $cell['value'];
                    $subjects[$subject][1] += $cell['maximum'];
                    $scored++;
                }
                $earned = array_sum(array_column($subjects,0));
                $maximum = array_sum(array_column($subjects,1));
                $rows[] = $person + compact('earned','maximum','offered','scored','recorded') + ['subjectCount'=>count($subjects),
                    'weighted'=>$maximum > 0 ? 100*$earned/$maximum : null,
                    'equal'=>$subjects ? array_sum(array_map(function ($s) {return 100*$s[0]/$s[1];},$subjects))/count($subjects) : null];
            }
            foreach (['weighted','equal'] as $mode) {
                $list = $this->rank($rows,$mode);
                $report['rankings'][$scope][$mode] = ['class'=>$list];
                foreach ($report['sections'] as $id=>$section) {
                    $report['rankings'][$scope][$mode][$id] = $this->assignRanks(array_values(array_filter($list,function ($row) use ($id) {
                        return $row['room'] == $id;
                    })));
                }
            }
        }
        $report['breakdowns'] = $this->breakdowns($report);
        return $report;
    }

    /** Only projected, deduplicated cells enter these lists. No further database reads. */
    private function breakdowns(array $report): array
    {
        $sets = ['subject'=>[], 'assessment'=>[]];
        foreach ($report['sections'] as $room=>$section) {
            $groups = [];
            foreach ($section['columns'] as $column) {
                $subject = $column['lesson_id'];
                $key = hash('sha256',$column['identity']);
                $groups['subject'][$subject][] = $column;
                $groups['assessment'][$key][] = $column;
            }
            foreach ($groups as $type=>$items) foreach ($items as $key=>$columns) {
                $first = $columns[0];
                $label = $first['subject'];
                $pool = true;
                if ($type === 'assessment') {
                    $pool = strpos($first['identity'],'verified:') === 0;
                    $label .= ' · '.$first['name'].' · '.($first['maximum'] === null
                        ? __('gradebook_report.unknown_max') : __('gradebook_report.from').' '.$first['maximum']);
                    if (!$pool) $label .= ' · '.$section['name'];
                }
                $sets[$type][$key]['label'] = $label;
                $sets[$type][$key]['pooled'] = $pool;
                $rows = [];
                foreach ($section['roster'] as $id) {
                    $earned = $maximum = $recorded = $scored = 0;
                    foreach ($columns as $column) {
                        $cell = $column['cells'][$id] ?? null;
                        if (!$cell) continue;
                        $recorded++;
                        if ($cell['maximum'] === null) continue;
                        $earned += $cell['value'];
                        $maximum += $cell['maximum'];
                        $scored++;
                    }
                    $rows[] = $report['people'][$id] + compact('earned','maximum','recorded','scored')
                        + ['offered'=>count($columns),'percent'=>$maximum ? 100*$earned/$maximum : null];
                }
                $sets[$type][$key]['lists'][$room] = $this->rank($rows,'percent');
            }
        }
        foreach ($sets as $type=>&$items) {
            $seen = [];
            foreach ($items as &$set) {
                $label = $set['label'];
                $seen[$label] = ($seen[$label] ?? 0)+1;
                if ($seen[$label]>1) $set['label'] .= ' ('.$seen[$label].')';
                if ($set['pooled'] && ($type === 'subject' || count($set['lists']) > 1)) {
                    $set['lists']['class'] = $this->rank(array_merge(...array_values($set['lists'])),'percent');
                }
            }
            unset($set);
        }
        unset($items);
        return $sets;
    }

    private function assessment(array $cells, $maximum, int $expected): array
    {
        $values = array_column($cells,'value');
        $high = max($values);
        $mean = array_sum($values)/count($values);
        return ['recorded'=>count($values),'expected'=>$expected,'high'=>$high,'low'=>min($values),'mean'=>$mean,
            'percent'=>$maximum !== null ? 100*$mean/$maximum : null,
            'top'=>array_keys(array_filter($cells,function ($cell) use ($high) {return $cell['value'] == $high;})),
            'zeros'=>count(array_filter($values,function ($v) {return $v == 0;})),
            'carried'=>count(array_filter(array_column($cells,'carried'))),
            'unpublished'=>count(array_filter(array_column($cells,'unpublished')))];
    }

    private function rank(array $rows, string $mode): array
    {
        foreach ($rows as &$row) $row['percent'] = $row[$mode];
        unset($row);
        usort($rows,function ($a,$b) {
            return (($b['percent'] ?? -1) <=> ($a['percent'] ?? -1)) ?: strcmp($a['name'],$b['name']) ?: ($a['id'] <=> $b['id']);
        });
        return $this->assignRanks($rows);
    }

    private function assignRanks(array $rows): array
    {
        $last = null;
        $rank = null;
        foreach ($rows as $idx=>&$row) {
            if ($row['percent'] === null) {
                $row['rank'] = null;
                continue;
            }
            // Tolerance is for floating point noise, not displayed rounding.
            if ($last === null || abs($last-$row['percent']) > 1e-10) {
                $rank = $idx+1;
                $last = $row['percent'];
            }
            $row['rank'] = $rank;
        }
        return $rows;
    }
}
