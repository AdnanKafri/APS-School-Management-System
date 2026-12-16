<?php

require __DIR__.'/../../vendor/autoload.php';
try {
    require __DIR__.'/lesson-batch-bootstrap.php';
    config(['multi_section_lessons.enabled'=>true]);
    $input = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
    $request = \Illuminate\Http\Request::create('/', 'POST', $input['payload']);
    $actor = \App\User::findOrFail($input['actor']);
    $request->setUserResolver(fn () => $actor);
    echo "ready\n";
    flush();
    echo json_encode(app(\App\Services\MultiSectionLessonCreation::class)->create($request), JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    fwrite(STDERR, get_class($e).PHP_EOL);
    exit(1);
}
