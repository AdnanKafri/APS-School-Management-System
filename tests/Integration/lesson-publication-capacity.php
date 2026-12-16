<?php

// Use the disposable suite's real outstanding reservations, never allocate 40 GiB.
if (!isset($database) || !preg_match('/^aladham_lesson_test_[a-f0-9]{16}$/D',$database)
    || DB::selectOne('SELECT DATABASE() AS db')->db !== $database) throw new RuntimeException('Fixture identity mismatch.');

(function () use ($check,$request,$json,$assertStatus,$autoReview,$confirmation,$receipt) {
    $m = 1048576;
    config(['lesson_content.max_files'=>20,'lesson_content.max_file_bytes'=>2040*$m,'lesson_content.max_total_bytes'=>2040*$m]);
    $policy = new class extends App\Services\LessonContentLimits {
        protected function runtime() {return ['post'=>140*1048576,'file'=>128*1048576,'count'=>5];}
    };
    $check($policy->values()===['max_files'=>5,'max_file_bytes'=>128*$m,'max_total_bytes'=>145332633], 'multipart profile unchanged');
    $check($policy->values(true)===['max_files'=>20,'max_file_bytes'=>128*$m,'max_total_bytes'=>2040*$m], 'independent POST profile');
    $check(app(App\Services\LessonContentLimits::class)->values()===['max_files'=>20,'max_file_bytes'=>2040*$m,'max_total_bytes'=>2040*$m], '2048M profile');
    $publisher=app(App\Services\LessonContentBulkPublishing::class);
    $storage=new class extends App\Services\LessonContentStorage {
        public $free;
        public function availableForPublication() {return $this->free;}
    };
    $capacity=Closure::bind(function (...$args) {return $this->capacity(...$args);},$publisher,$publisher);
    $deny=function ($operation,$key) use ($check) {
        try { $operation(); $check(false,'capacity should reject '.$key); }
        catch (Illuminate\Validation\ValidationException $e) {
            $check($e->errors()['lesson_content_bulk'][0]===__('lesson_content_bulk.'.$key),'precise '.$key.' rejection');
        }
    };
    $input=2040*$m;
    $reserve=$publisher->diskReserve(null);
    $storage->free=$reserve+20*$input;
    $check($capacity($storage,20,$input,20,null,true)===40800*$m,'20 independent destinations');
    $deny(fn ()=>$capacity($storage,20,$input+1,20),'capacity');
    $deny(fn ()=>$capacity($storage,20,$input,21),'capacity');
    $storage->free--;
    $deny(fn ()=>$capacity($storage,20,$input,20,null,true),'space');
    $storage->free=$reserve+2*$input-1;
    $deny(fn ()=>$capacity($storage,20,$input,1,null,true),'space');
    $storage->free=$reserve+19*$input;
    $row=(object)['id'=>0,'payload'=>json_encode(['stage_binding'=>'fixture','stage_ms'=>3000])];
    $check($capacity($storage,20,$input,20,$row)===40800*$m,'promotion leaves 19 copies');
    $row->payload=json_encode(['stage_binding'=>'fixture','stage_ms'=>6000]);
    $deny(fn ()=>$capacity($storage,20,$input,20,$row),'duration');
    $ready=$autoReview();
    $held=$receipt($ready);
    $check($publisher->diskReserve(null)===$reserve+json_decode($held->plan,true)['copy_bytes'],'competing review reserves disk');
    $assertStatus($request('POST','publish',$confirmation($ready)),200,'capacity fixture publish');
    $check($publisher->diskReserve(null)===$reserve,'completed operation no longer reserves space');
})();
