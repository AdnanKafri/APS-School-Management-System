<?php

namespace App\Http\Controllers;

use App\Services\LessonContentBulkPublishing;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class LessonContentBulkController extends Controller
{
    public function options(int $source, LessonContentBulkPublishing $bulk)
    {
        return $this->respond(fn () => $bulk->options($source));
    }

    public function review(Request $request, int $source, LessonContentBulkPublishing $bulk)
    {
        if ($request->has('tickets')) {
            return $this->respond(function () use ($bulk,$request,$source) {
                $bulk->requireReady();
                return app(\App\Services\LessonFileTransfers::class)->assemble($request,$source,
                    fn ($assembled) => $bulk->review($assembled,$source));
            });
        }
        return $this->respond(fn () => $bulk->review($request, $source));
    }

    public function release(Request $request, int $source, LessonContentBulkPublishing $bulk)
    {
        return $this->respond(function () use ($request,$source,$bulk) {
            $bulk->requireReady();
            return app(\App\Services\LessonFileTransfers::class)->release($request,$source);
        });
    }

    public function transfer(Request $request, int $source, LessonContentBulkPublishing $bulk)
    {
        return $this->respond(function () use ($request,$source,$bulk) {
            $bulk->requireReady();
            return app(\App\Services\LessonFileTransfers::class)->receive($request,$source);
        });
    }

    public function publish(Request $request, int $source, LessonContentBulkPublishing $bulk)
    {
        abort_if($request->allFiles(), 422, __('lesson_content_bulk.invalid'));
        return $this->respond(fn () => $bulk->publish($request, $source));
    }

    public function status(int $source, string $operation, LessonContentBulkPublishing $bulk)
    {
        return $this->respond(fn () => $bulk->status($source, $operation));
    }

    private function respond(callable $action)
    {
        try {
            $data = $action();
            $pending = in_array($data['state'] ?? null, ['staging','publishing'], true);
            return response()->json($data, $pending ? 202 : 200)->header('Cache-Control', 'no-store');
        } catch (ValidationException | HttpExceptionInterface | ModelNotFoundException $error) {
            throw $error;
        } catch (\Throwable $error) {
            report($error);
            return response()->json(['message'=>__('lesson_content_bulk.pending')], 503)->header('Cache-Control', 'no-store');
        }
    }
}
