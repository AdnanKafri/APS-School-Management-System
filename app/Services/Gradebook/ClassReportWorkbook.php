<?php

namespace App\Services\Gradebook;

use RuntimeException;
use ZipArchive;

/** Minimal typed OOXML writer for this report; no formula or external-link support. */
final class ClassReportWorkbook
{
    private const NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    private const REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    public function write(array $report, string $path, array $options = []): void
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) throw new RuntimeException('Workbook unavailable.');
        try {
            $names = [];
            $sheets = $relationships = $types = $printTitles = '';
            $index = 0;
            foreach ($this->pages($report,$options) as [$title,$page]) {
                $name = $this->sheetName($title,$names);
                [$xml,$last,$freeze,$columns] = $page;
                $this->add($zip,'xl/worksheets/sheet'.(++$index).'.xml',$xml);
                $sheets .= $this->sheetTag($index,$name);
                $prefix = "'".str_replace("'","''",$name)."'!";
                $repeat = $prefix.'$1:$'.$freeze;
                if ($columns) $repeat .= ','.$prefix.'$A:$'.$this->column($columns);
                foreach (['Print_Titles'=>$repeat,'Print_Area'=>$prefix.'$A$1:'.$last] as $key=>$ref) {
                    $printTitles .= '<definedName name="_xlnm.'.$key.'" localSheetId="'.($index-1).'">'.$this->xml($ref).'</definedName>';
                }
            }
            for ($i=1;$i<=$index;$i++) {
                $relationships .= '<Relationship Id="rId'.$i.'" Type="'.self::REL.'/worksheet" Target="worksheets/sheet'.$i.'.xml"/>';
                $types .= '<Override PartName="/xl/worksheets/sheet'.$i.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
            }
            $this->add($zip,'[Content_Types].xml','<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                .'<Default Extension="xml" ContentType="application/xml"/>'
                .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'.$types.'</Types>');
            $rel = '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
            $this->add($zip,'_rels/.rels',$rel.'<Relationship Id="rId1" Type="'.self::REL.'/officeDocument" Target="xl/workbook.xml"/></Relationships>');
            $this->add($zip,'xl/_rels/workbook.xml.rels',$rel.$relationships.'<Relationship Id="styles" Type="'.self::REL.'/styles" Target="styles.xml"/></Relationships>');
            $this->add($zip,'xl/workbook.xml','<workbook xmlns="'.self::NS.'" xmlns:r="'.self::REL.'"><bookViews><workbookView/></bookViews><sheets>'.$sheets.'</sheets><definedNames>'.$printTitles.'</definedNames></workbook>');
            $this->add($zip,'xl/styles.xml',$this->styles());
        } finally {
            if (!$zip->close()) throw new RuntimeException('Workbook could not be finalized.');
        }
    }

    private function pages(array $r, array $options): \Generator
    {
        $kind = $options['report'] ?? 'full';
        $t = function ($key) {return __('gradebook_report.'.$key);};
        $labels = function (...$keys) use ($t) {return array_map($t,$keys);};
        $room = $options['room'] ?? 'class';
        if (in_array($kind,['ranking','rankings'],true)) {
            yield from $this->rankingPages($r,$options);
            return;
        }
        if ($kind === 'full') {
            $s = $r['summary'];
            $rows = [];
            foreach (['students'=>count($r['people']),'sections'=>count($r['sections']),'subjects'=>$s['subjects'],
                'recorded'=>$s['recorded'],'coverage'=>$this->coverage($s),'ungraded'=>$s['ungraded'],'clarify'=>$s['clarify'],'missing'=>$s['missing'],
                'issues'=>max($s['rejected'],count($r['issues'])),'carried'=>$s['carried'],'unpublished'=>$s['unpublished']] as $key=>$value) {
                $rows[] = [$t($key),$value];
            }
            yield [$t('class_summary'),$this->table($r,$t('class_summary'),[],[38,30],$rows)];
        }
        if ($kind === 'full' || $kind === 'section') {
            foreach ($r['sections'] as $id=>$section) {
                if ($room === 'class' || $room == $id) yield [$section['name'],$this->section($r,$section)];
            }
        }
        if ($kind === 'full' || $kind === 'stats') {
            $rows = $styles = [];
            foreach ($r['subjects'] as $s) {
                $rows[] = [$s['name'],$s['groups'],$s['recorded'],$s['scored'],$s['maximum'] ? $s['earned'] : null,
                    $s['maximum'] ?: null,$s['maximum'] ? $s['earned']/$s['maximum'] : null];
                $styles[count($rows)+3] = [6=>7];
            }
            yield [$t('export_stats'),$this->table($r,$t('export_stats'),
                $labels('subject','groups','recorded','scored','earned','maximum','percent'),[25,16,16,18,16,14,14],$rows,$styles)];
            $rows = $styles = $leaders = [];
            foreach ($r['assessments'] as $a) {
                $st = $a['stats'];
                $rooms = array_map(function ($id) use ($r) {return $r['sections'][$id]['name'];},$a['rooms']);
                $rows[] = [$a['subject'],$a['name'],implode('، ',$rooms),$a['maximum'],$st['high'],$st['low'],$st['mean'],
                    $st['percent'] === null ? null : $st['percent']/100,$st['recorded'],$this->coverage($st),count($st['top'])];
                $styles[count($rows)+3] = [6=>11,7=>7];
                foreach ($st['top'] as $id) {
                    $person = $r['people'][$id];
                    $leaders[] = [$a['subject'],$a['name'],$st['high'],$person['name'],$r['sections'][$person['room']]['name']];
                }
            }
            yield [$t('assessments'),$this->table($r,$t('assessments'),
                $labels('subject','assessment','sections','maximum','high','low','average','percent','recorded','coverage','top'),
                [19,20,29,9,10,10,11,12,12,13,14],$rows,$styles)];
            yield [$t('leaders'),$this->table($r,$t('leaders'),$labels('subject','assessment','high','student','section'),
                [21,23,11,34,21],$leaders,[],3)];
        }
        if ($kind === 'full' || $kind === 'comparison') {
            $rows = $averages = $styles = [];
            foreach ($r['sections'] as $section) {
                $s = $section['summary'];
                $rows[] = [$section['name'],count($section['roster']),$s['subjects'],$s['occurrences'],$s['recorded'],
                    $this->coverage($s),$s['ungraded'],$s['clarify'],$s['missing'],$s['rejected'],$s['unpublished'],$s['carried']];
            }
            yield [$t('section_compare'),$this->table($r,$t('section_compare'),
                $labels('section','students','subjects','occurrences','recorded','coverage','ungraded','clarify','missing','issues','unpublished','carried'),
                [18,9,12,12,12,12,16,18,12,13,11,11],$rows)];
            $gaps = [];
            foreach ($r['sections'] as $section) foreach (['ungraded','clarify'] as $category) {
                foreach ($section[$category] as $label) $gaps[] = [$section['name'],$label,$t($category)];
            }
            if ($gaps) yield [$t('coverage_gaps'),$this->table($r,$t('coverage_gaps'),$labels('section','assessment','notes'),[21,32,40],$gaps)];
            foreach ($r['comparisons'] as $key=>$rooms) {
                $a = $r['assessments'][$key];
                foreach ($rooms as $id=>$st) {
                    $averages[] = [$a['subject'],$a['name'],$r['sections'][$id]['name'],$a['maximum'],$st['high'],$st['low'],$st['mean'],$this->coverage($st)];
                    $styles[count($averages)+3] = [6=>11];
                }
            }
            if ($averages) yield [$t('comparable'),$this->table($r,$t('comparable'),
                $labels('subject','assessment','section','maximum','high','low','average','coverage'),[22,24,22,12,11,11,12,15],$averages,$styles)];
        }
        if ($kind !== 'full') return;
        foreach ($r['rankings'] as $scope=>$methods) foreach ($methods as $method=>$lists) {
            $sectionRanks = $rows = $styles = [];
            foreach ($r['sections'] as $id=>$section) foreach ($lists[$id] as $entry) $sectionRanks[$entry['id']] = $entry['rank'];
            foreach ($lists[$room] as $entry) {
                $incomplete = $entry['recorded'] < $entry['offered'] || $entry['scored'] < $entry['recorded'];
                $rows[] = [$entry['rank'],$entry['name'],$r['sections'][$entry['room']]['name'],$sectionRanks[$entry['id']],
                    $entry['maximum'] ? $entry['earned'] : null,$entry['maximum'] ?: null,
                    $entry['percent'] === null ? null : $entry['percent']/100,$entry['recorded'].' / '.$entry['offered'],
                    $entry['scored'],$entry['subjectCount'],$incomplete ? $t('incomplete') : ''];
                $styles[count($rows)+3] = [6=>7];
                if ($entry['rank'] === 1) $styles[count($rows)+3][0] = 12;
            }
            $header = $labels('rank','student','section','section_rank','earned','maximum','percent','coverage','scored','subjects','notes');
            $widths = [10,32,18,11,12,10,13,11,13,11,18];
            $title = $t('ranking').' · '.$t($scope).' · '.$t($method);
            $note = $scope === 'academic' && $r['excludedNames'] ? $t('exclusions').' '.implode('، ',$r['excludedNames']) : '';
            yield [$t('rank').' '.$t('short_'.$scope).' · '.$t('short_'.$method),
                $this->table($r,$title,$header,$widths,$rows,$styles,1,$note)];
        }
    }

    private function rankingPages(array $r,array $options): \Generator
    {
        $t = function ($key) {return __('gradebook_report.'.$key);};
        $all = $options['report'] === 'rankings';
        $type = $options['type'] ?? 'overall';
        $limit = $options['limit'] ?? 'all';
        foreach ($all ? ['class','each'] : [$options['room']] as $room) {
            $context = $room === 'class' ? $t('classwide') : ($room === 'each' ? $t('independent') : $r['sections'][$room]['name']);
            $suffix = $room === 'class' ? $t('by_class') : $t('sections');
            if ($all || $type === 'overall') {
                foreach ($r['rankings'] as $scope=>$methods) foreach ($methods as $method=>$lists) {
                    if (!$all && ($scope !== $options['scope'] || $method !== $options['method'])) continue;
                    $short = $t('short_'.$scope).' · '.$t('short_'.$method).' · '.$suffix;
                    $heading = $t($scope).' · '.$t($method).' · '.$context;
                    yield [$short,$this->rankSheet($r,$heading,[['label'=>'','lists'=>$lists]],$room,$limit)];
                }
            }
            foreach ($r['breakdowns'] as $category=>$sets) {
                if (!$all && $category !== $type) continue;
                if (!$all && $options['item'] !== 'all') $sets = [$sets[$options['item']]];
                $sets = array_filter($sets,function ($set) use ($room) {
                    return $room === 'each' || isset($set['lists'][$room]);
                });
                if (!$sets) continue;
                $label = $t($category.'_rank');
                yield [$label.' · '.$suffix,$this->rankSheet($r,$label.' · '.$context,$sets,$room,$limit)];
            }
        }
    }

    private function rankSheet(array $r,string $title,array $sets,string $room,string $limit): array
    {
        $t = function ($key) {return __('gradebook_report.'.$key);};
        $class = $room === 'class';
        $widths = $class ? [9,28,16,11,10,12,12] : [10,33,12,12,13,14];
        $header = ['rank','student','earned','maximum','percent','coverage_label'];
        if ($class) array_splice($header,2,0,['section']);
        $last = $this->column(count($widths));
        if ($limit !== 'all') $title .= ' · '.$t('top'.$limit);
        $rows = [[$t('school').' · '.$r['class']->name.' · '.$this->context($r)],[$title],array_map($t,$header)];
        $styles = $breaks = [];
        $merges = ['A1:'.$last.'1','A2:'.$last.'2'];
        $rooms = $room === 'each' ? array_keys($r['sections']) : [$room];
        foreach ($rooms as $key) foreach ($sets as $set) {
            if (!isset($set['lists'][$key])) continue;
            $heading = $set['label'];
            if ($room === 'each') $heading = trim($r['sections'][$key]['name'].'   '.$heading);
            if (count($rows)>3) $breaks[] = count($rows);
            if ($heading !== '') {
                $rows[] = [$heading];
                $line = count($rows);
                $merges[] = 'A'.$line.':'.$last.$line;
                $styles[$line][0] = 2;
            }
            $start = count($rows);
            foreach ($set['lists'][$key] as $entry) {
                if ($limit !== 'all' && ($entry['rank'] === null || $entry['rank'] > (int)$limit)) break;
                $values = [$entry['rank'],$entry['name']];
                if ($class) $values[] = $r['sections'][$entry['room']]['name'];
                $values[] = $entry['maximum'] ? $entry['earned'] : null;
                $values[] = $entry['maximum'] ?: null;
                $values[] = $entry['percent'] === null ? null : $entry['percent']/100;
                $values[] = $entry['recorded'].' / '.$entry['offered'].($entry['scored'] < $entry['recorded'] ? "\n".$t('incomplete') : '');
                $rows[] = $values;
                $line = count($rows);
                $styles[$line] = [1=>$line%2 ? 8 : 9,count($widths)-2=>7];
                if ($entry['rank'] === 1) $styles[$line][0] = 12;
            }
            if ($start === count($rows)) {
                $rows[] = [$t('no_match')];
                $merges[] = 'A'.count($rows).':'.$last.count($rows);
            }
        }
        return $this->worksheet($rows,$widths,$merges,3,0,$styles,$breaks);
    }

    private function coverage(array $s): string
    {
        return $s['recorded'].' / '.$s['expected'];
    }

    private function table(array $r,string $title,array $header,array $widths,array $data,array $styles = [],?int $name = null,string $note = ''): array
    {
        $last = $this->column(count($widths));
        $rows = [[__('gradebook_report.school').' · '.$title],[$r['class']->name.' · '.$this->context($r)]];
        $merges = ['A1:'.$last.'1','A2:'.$last.'2'];
        if ($header) $rows[] = $header;
        $freeze = count($rows);
        foreach ($data as $values) {
            $rows[] = $values;
            if ($name !== null) $styles[count($rows)][$name] = count($rows)%2 ? 8 : 9;
        }
        if ($note || !$data) {
            $rows[] = [$note ?: __('gradebook_report.no_match')];
            $merges[] = 'A'.count($rows).':'.$last.count($rows);
        }
        return $this->worksheet($rows,$widths,$merges,$freeze,0,$styles);
    }

    private function section(array $r,array $section): array
    {
        $columns = $section['columns'];
        $widths = $columns ? array_merge([7,32],array_fill(0,count($columns),16)) : [9,51];
        $last = $this->column(count($widths));
        $class = $r['class']->name;
        $label = $section['name'];
        $base = preg_replace('/^الصف\s+/u','',$class);
        if (mb_strpos(str_replace('أ','ا',$label),str_replace('أ','ا',$base)) !== 0) $label = $class.' · '.$label;
        $rows = [[__('gradebook_report.school').' · '.$label],[$this->context($r)]];
        $merges = ['A1:'.$last.'1','A2:'.$last.'2','A3:A4','B3:B4'];
        $groups = ['#',__('gradebook_report.student')];
        $sub = [null,null];
        $special = $legend = [];
        foreach ($columns as $j=>$a) {
            $groups[] = $a['subject'];
            $sub[] = $a['name'].($a['maximum'] === null ? '' : "\n".__('gradebook_report.from').' '.$a['maximum']);
        }
        for ($i=0;$i<count($columns);$i=$end+1) {
            $end = $i;
            while (isset($columns[$end+1]) && $columns[$end+1]['lesson_id'] === $columns[$i]['lesson_id']) $groups[++$end+2] = null;
            if ($end > $i) $merges[] = $this->column($i+3).'3:'.$this->column($end+3).'3';
        }
        $rows[] = $groups;
        $rows[] = $sub;
        foreach ($section['roster'] as $i=>$student) {
            $values = [$i+1,$r['people'][$student]['name']];
            $line = count($rows)+1;
            $special[$line][1] = $i%2 ? 9 : 8;
            foreach ($columns as $j=>$column) {
                $cell = $column['cells'][$student] ?? null;
                $values[] = $cell['value'] ?? null;
                if ($cell && ($cell['carried'] || $cell['unpublished'])) {
                    $style = $cell['carried'] ? ($cell['unpublished'] ? 6 : 4) : 5;
                    $special[$line][$j+2] = $style;
                    $legend[$style] = __('gradebook_report.'.[4=>'carried',5=>'unpublished',6=>'both'][$style]);
                }
            }
            $rows[] = $values;
        }
        if (!$columns || !$section['roster']) $legend[3] = __('gradebook_report.'.($section['roster']?'no_grades':'no_students'));
        foreach ($legend as $style=>$label) {
            $rows[] = [$label];
            $special[count($rows)][0] = $style;
            $merges[] = 'A'.count($rows).':B'.count($rows);
        }
        return $this->worksheet($rows,$widths,$merges,4,$columns ? 2 : 0,$special);
    }

    private function worksheet(array $rows,array $widths,array $merges,int $freeze,int $columns,array $special,array $breaks = []): array
    {
        $wide = array_sum($widths) > 176 || (bool)$breaks;
        $orientation = array_sum($widths) > 99 ? 'landscape' : 'portrait';
        $start = $this->column($columns+1).($freeze+1);
        $pane = $columns ? 'bottomRight' : 'bottomLeft';
        $xml = '<worksheet xmlns="'.self::NS.'"><sheetPr><pageSetUpPr fitToPage="'.(int)!$wide.'"/></sheetPr>'
            .'<sheetViews><sheetView workbookViewId="0" rightToLeft="1" showGridLines="0">'
            .'<pane '.($columns ? 'xSplit="'.$columns.'" ' : '').'ySplit="'.$freeze.'" topLeftCell="'.$start.'" activePane="'.$pane.'" state="frozen"/>'
            .'<selection pane="'.$pane.'" activeCell="'.$start.'" sqref="'.$start.'"/></sheetView></sheetViews>'
            .'<sheetFormatPr defaultRowHeight="20"/><cols>';
        foreach ($widths as $i=>$width) $xml .= '<col min="'.($i+1).'" max="'.($i+1).'" width="'.$width.'" customWidth="1"/>';
        $xml .= '</cols><sheetData>';
        foreach ($rows as $i=>$values) {
            $row = $i+1;
            $color = $row === 1 ? 1 : ($row === 2 ? 13 : ($row <= $freeze ? 2 : ($row%2 ? 3 : 10)));
            $height = $row === 1 ? 25 : ($row <= 2 ? 20 : ($row <= $freeze ? 33 : 21));
            if (count($values) === 1 && is_string($values[0])) {
                $height = max($height,ceil(mb_strlen($values[0])/max(1,array_sum($widths)*0.8))*16+5);
            }
            foreach ($values as $j=>$value) {
                if (!is_string($value) || count($values) === 1) continue;
                $lines = 0;
                foreach (explode("\n",$value) as $line) $lines += max(1,ceil(mb_strlen($line)/max(1,$widths[$j]-2)));
                if ($lines > 1) $height = max($height,min(409,15*$lines+5));
            }
            $xml .= '<row r="'.$row.'" ht="'.$height.'" customHeight="1">';
            foreach ($values as $j=>$value) {
                $cell = '<c r="'.$this->column($j+1).$row.'" s="'.($special[$row][$j] ?? $color).'"';
                if ($value === null) $xml .= $cell.'/>';
                elseif (is_float($value) || is_int($value)) $xml .= $cell.'><v>'.json_encode($value).'</v></c>';
                else $xml .= $cell.' t="inlineStr"><is><t xml:space="preserve">'.$this->xml($value).'</t></is></c>';
            }
            $xml .= '</row>';
        }
        $xml .= '</sheetData>';
        if ($merges) {
            $xml .= '<mergeCells count="'.count($merges).'">';
            foreach ($merges as $ref) $xml .= '<mergeCell ref="'.$ref.'"/>';
            $xml .= '</mergeCells>';
        }
        $xml .= '<printOptions horizontalCentered="1"/><pageMargins left="0.3" right="0.3" top="0.42" bottom="0.42" header="0.18" footer="0.18"/>'
            .'<pageSetup paperSize="9" orientation="'.$orientation.'" '.($wide ? 'scale="82"' : 'fitToWidth="1" fitToHeight="0"').' usePrinterDefaults="0"/>';
        if ($breaks) {
            $xml .= '<rowBreaks count="'.count($breaks).'" manualBreakCount="'.count($breaks).'">';
            foreach ($breaks as $break) $xml .= '<brk id="'.$break.'" min="0" max="16383" man="1"/>';
            $xml .= '</rowBreaks>';
        }
        return [$xml.'</worksheet>','$'.$this->column(count($widths)).'$'.count($rows),$freeze,$columns];
    }

    private function styles(): string
    {
        $fills = '<fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>';
        foreach (['DBEBF4','D2F2E6','FFE7C6','E6DBFC','F3F7FB','D6E6FA'] as $rgb) {
            $fills .= '<fill><patternFill patternType="solid"><fgColor rgb="FF'.$rgb.'"/><bgColor indexed="64"/></patternFill></fill>';
        }
        $border = '';
        foreach (['left','right','top','bottom'] as $side) $border .= '<'.$side.' style="thin"><color rgb="FFBDCEDD"/></'.$side.'>';
        // 4-6 are reserved for carried, unpublished and combined states.
        $xfs = '';
        $styles = [[0,0,0],[2,0,0],[1,2,0],[0,0,0],[0,3,0],[0,4,0],[0,5,0],[1,0,10],
            [0,0,0],[0,6,0],[0,6,0],[0,0,2],[1,7,0],[1,6,0]];
        foreach ($styles as $i=>[$font,$fill,$number]) {
            $align = in_array($i,[8,9]) ? 'right' : 'center';
            $xfs .= '<xf fontId="'.$font.'" fillId="'.$fill.'" borderId="1" numFmtId="'.$number.'" xfId="0" applyAlignment="1" applyFill="1" applyFont="1" applyBorder="1" applyNumberFormat="1"><alignment horizontal="'.$align.'" vertical="center" wrapText="1"/></xf>';
        }
        $fonts = '';
        foreach ([11,11,14] as $i=>$size) $fonts .= '<font>'.($i?'<b/>':'').'<sz val="'.$size.'"/><color rgb="FF193954"/><name val="Arial"/></font>';
        return '<styleSheet xmlns="'.self::NS.'"><fonts count="3">'.$fonts.'</fonts><fills count="8">'.$fills.'</fills>'
            .'<borders count="2"><border/><border>'.$border.'<diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="'.count($styles).'">'.$xfs.'</cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
    }

    private function context(array $r): string {return $r['year']->name.' · '.$r['term']->term;}
    private function sheetTag(int $id, string $name): string {return '<sheet name="'.$this->xml($name).'" sheetId="'.$id.'" r:id="rId'.$id.'"/>';}
    private function add(ZipArchive $zip, string $path, string $xml): void
    {
        if (!$zip->addFromString($path,'<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'.$xml)) throw new RuntimeException('Workbook part unavailable.');
    }
    private function xml(string $text): string
    {
        $text = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u','',$text) ?? '';
        return htmlspecialchars(mb_substr($text,0,32767),ENT_XML1 | ENT_QUOTES,'UTF-8');
    }
    private function sheetName(string $value, array &$names): string
    {
        $base = trim(str_replace(['[',']','*','?','/','\\',':'],' ',$value)," '\t\r\n") ?: 'Section';
        for ($i=1;;$i++) {
            $suffix = $i===1 ? '' : ' ('.$i.')';
            $name = rtrim(mb_substr($base,0,31-strlen($suffix))," '").$suffix;
            $key = mb_strtolower($name);
            if (!isset($names[$key])) {$names[$key]=true;return $name;}
        }
    }
    private function column(int $number): string
    {
        $s = '';
        while ($number) {$number--; $s = chr(65+$number%26).$s; $number = intdiv($number,26);}
        return $s;
    }
}
