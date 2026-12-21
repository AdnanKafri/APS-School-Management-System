<?php

namespace App\Http\Controllers\Admin;

use App\Classe;
use App\Http\Controllers\Controller;
use App\Services\Gradebook\{ClassReport, ClassReportWorkbook};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

final class GradebookClassReportController extends Controller
{
    private const PRIVATE_HEADERS = ['Cache-Control'=>'private, no-store, max-age=0','X-Content-Type-Options'=>'nosniff'];

    public function show(Request $request, int $classId, ClassReport $service)
    {
        // All display filters are local controls; they never alter export scope.
        abort_if($request->query(),422,__('gradebook_report.context'));
        $report = DB::transaction(function () use ($service,$classId) {return $service->build(Classe::findOrFail($classId));});
        return response()->view('admin.gradebook.class_report',compact('report'),200,self::PRIVATE_HEADERS);
    }

    public function excel(Request $request, int $classId, ClassReport $service, ClassReportWorkbook $writer)
    {
        $options = $request->query();
        $kind = $options['report'] ?? 'full';
        $rules = [
            'full'=>[],
            'section'=>['room'=>'required|integer|min:1'],
            'stats'=>[], 'comparison'=>[], 'rankings'=>[],
            'ranking'=>['room'=>'required|string','scope'=>'required|in:all,academic','method'=>'required|in:weighted,equal'],
        ];
        $type = $options['type'] ?? 'overall';
        if ($kind === 'ranking') {
            abort_unless(in_array($type,['overall','subject','assessment'],true),422);
            $common = ['type'=>'sometimes|required|string','limit'=>'sometimes|required|string|in:all,3,5,10'];
            $rules['ranking'] = $common + ($type === 'overall' ? $rules['ranking']
                : ['room'=>'required|string','item'=>'required|string']);
        }
        abort_unless(is_string($kind) && isset($rules[$kind]),422);
        $fields = $rules[$kind] + ($kind === 'full' ? [] : ['report'=>'required|string']);
        abort_if(array_diff_key($options,$fields) || validator($options,$fields)->fails(),422);
        $report = DB::transaction(function () use ($service,$classId) {return $service->build(Classe::findOrFail($classId));});
        $room = $options['room'] ?? 'class';
        $independent = $kind === 'ranking' && $room === 'each';
        abort_if(!$independent && $room !== 'class' && !isset($report['sections'][$room]),422);
        $label = __('gradebook_report.export_'.$kind);
        if ($independent) $label .= '-'.__('gradebook_report.independent');
        elseif ($room !== 'class') $label .= '-'.$report['sections'][$room]['name'];
        if ($kind === 'ranking') {
            if ($type === 'overall') {
                $label .= '-'.__('gradebook_report.'.$options['scope']).'-'.__('gradebook_report.'.$options['method']);
            } else {
                $item = $options['item'];
                $sets = $report['breakdowns'][$type];
                if ($item !== 'all') {
                    abort_unless(isset($sets[$item]),422);
                    $sets = [$sets[$item]];
                }
                abort_unless(collect($sets)->contains(function ($set) use ($room,$independent) {
                    return $independent || isset($set['lists'][$room]);
                }),422);
                $label .= '-'.__('gradebook_report.'.$type.'_rank');
                if ($item !== 'all') $label .= '-'.$sets[0]['label'];
            }
            if (($options['limit'] ?? 'all') !== 'all') $label .= '-'.__('gradebook_report.top'.$options['limit']);
        }
        // No public URL and no persistent workbook. Use the PHP account's temp directory.
        $path = tempnam(sys_get_temp_dir(),'gradebook-class-');
        if ($path === false) throw new RuntimeException('Workbook temporary storage unavailable.');
        try {
            $writer->write($report,$path,$options);
            $context = implode('-',[$report['class']->name,$report['year']->name,$report['term']->term]);
            $filename = preg_replace('~[\x00-\x1F\x7F/\\\\:"*?<>|]~u','-',$label.'-'.$context).'.xlsx';
            return response()->download($path,$filename,self::PRIVATE_HEADERS + [
                'Content-Type'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])->deleteFileAfterSend(true);
        } catch (Throwable $e) {
            @unlink($path);
            throw $e;
        }
    }
}
