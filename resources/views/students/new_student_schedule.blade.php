@extends('students.layouts.app4')
@section('title')
School
@endsection
@section('css')
<link rel="stylesheet" href="{{ asset('student/assets/css/student-timetable.css') }}">
@endsection

@section('content')
<div class="main-panel sp-schedule-page">
  <ul class="breadcrumbs" style="padding-bottom: 7px;
	padding-top: 11px;">

	  <li class="li"><a href="{{ route('dashboard.student.lessons',$student->id) }}">الصفحة الرئيسية</a></li>
	  <li class="li"><a href="#">جدول الدوام</a></li>

   </ul>
    <div class="content-wrapper pb-0">
      <!--content -->
        <!--card of subjects-->
       <!-- start new-->
       @if (session()->has('success'))

       <script>
           window.onload = function() {
               notif({
                   msg: "  تم التخزين بنجاح  ",
                   type: "success"
               })
           }

       </script>
   @endif
       @if (session()->has('otherday'))

       <script>
           window.onload = function() {
               notif({
                   msg: " {{ session()->get('otherday') }} ",
                   type: "warning"
               })
           }

       </script>
   @endif
       @if (session()->has('othertime'))

       <script>
           window.onload = function() {
               notif({
                   msg: " {{ session()->get('othertime') }} ",
                   type: "warning"
               })
           }

       </script>
   @endif
   @if ($errors->any())

           @foreach ($errors->all() as $error)
           {{-- <li>{{ $error }}</li> --}}
           <script>
               window.onload = function() {
                   notif({
                       msg: `{{  $error }}`  ,
                       type: "error"
                   })
               }

           </script>
           @endforeach

   @endif
   {{-- <div class="col-md-12" style="text-align:end">
    <button class="btn3 print" style="width: 140px;
    padding-top: 10px;
    padding-bottom: 10px;">طباعة </button>
  </div> --}}

<h1 class="sp-timetable-title">برنامج الدوام</h1>
<div class="sp-timetable-legend" role="group" aria-label="دليل ألوان الجدول">
  <span class="btn-primary">اللون الافتراضي</span>
  <span class="btn-info">اليوم الحالي</span>
  <span class="btn-success">يمكن الدخول للدرس</span>
  <span class="btn-danger">تم حضورالدرس</span>
  <span class="btn-warning">الدرس لا يحوي رابط</span>
</div>
<div class="sp-timetable-container">
  @php
      $lecture_times = $lecture_times->sortBy(function ($slot) { return $slot->start_time->format('H:i'); });
  @endphp
  <table class="sp-timetable" id="dvContainer" role="table">
      <caption class="sr-only">برنامج الدوام الأسبوعي: الأيام والحصص والمعلمون</caption>
      <thead role="rowgroup">
        <tr role="row">
          <th scope="col">اليوم</th>
          @foreach ($lecture_times as $key => $value)

              <th scope="col"> {{ $value['name'] }} <br>
                <span class="sp-timetable-time" dir="ltr"> {{ $value['start_time']->format('H:i')  }} - {{ $value['end_time']->format('H:i')  }} </span>
              </th>
          @endforeach


          {{-- <th scope="col"> محتوى الدرس</th> --}}
        </tr>
      </thead>
      <tbody role="rowgroup">
          <?php
           $i = 1;
          ?>
          @foreach ($schedule as $key => $schedule_day)
              @php
                   $week = [
                              0 => 'السبت',
                              1 => 'الأحد',
                              2 => 'الاثنين',
                              3 => 'الثلاثاء',
                              4 => 'الأربعاء',
                              5 => 'الخميس',
                              6 => 'الجمعة',
                          ] ;

                  $day_name = $week[$key] ;
              @endphp
              <tr role="row">
                  <th class="sp-timetable-day" scope="row" role="rowheader">{{ $week[$key] }}</th>
                  @foreach ($lecture_times as $key => $lecture_time)

                      @php
                      $lesson_name2 =  '' ;
                      $title =  ' حصة اسبوعية' ;
                      $google_meeting_link =  '' ;
                      $teacher_name2 =    '';
                      $background =    'btn-primary';
                      $passToStream  = true ;
                      $go_to_google = false ;
                      if ( $lecture_time->type == 2){
                          $background = 'btn-primary2';
                          $lesson_name2 = '';
                          $passToStream  = false ;
                      }


                      @endphp



                      @foreach ($schedule_day as $key2 => $lesson_time)


                          @if(  $lecture_time->id == $lesson_time->lecture_time_id)
                              @php
                                  $lesson_name2 =    $lesson_time->lesson->name ;
                                  $x =$lesson_time->teacher->first_name ;
                                  $y =$lesson_time->teacher->last_name ;
                                  $teacher_name2 =  "($x    $y)"  ;
                                  $meeting_link = $lesson_time->meeting_link ;
                                  $lesson_time_id = $lesson_time->id ;

                                  if( isset($lesson_time->attendance) && $lesson_time->attendance == false  &&  $lesson_time->inter == false)
                                      $background = 'btn-info';
                                  else if(isset($lesson_time->attendance) && $lesson_time->attendance == false &&  $lesson_time->inter == true && isset($lesson_time->meeting_link )){
                                      $background = 'btn-success';
                                      $title = ' الدخول للحصة';
                                      $google_meeting_link = $lesson_time->meeting_link ;
                                      $go_to_google = true;

                                  }
                                  else if(isset($lesson_time->attendance) && $lesson_time->meeting_link == null){
                                      $background = 'btn-warning';
                                      $title = 'لا يوجد درس مجدول';
                                  }
                                  else if(isset($lesson_time->attendance) && $lesson_time->attendance == true  ){
                                      $background = 'btn-danger';
                                      $go_to_google = true ;
                                      $lesson_time_id = $lesson_time->id ;
                                  }
                                  else
                                      $background = 'btn-primary';

                              @endphp


                          @endif



                      @endforeach

                      <td role="cell">
                          <div class="sp-timetable-period">
                              <span>{{ $lecture_time['name'] }}</span>
                              <span class="sp-timetable-time" dir="ltr">{{ $lecture_time['start_time']->format('H:i') }} - {{ $lecture_time['end_time']->format('H:i') }}</span>
                          </div>
                          {{-- <a class="sp-timetable-lesson btn  @if( $lecture_time->type == 1 ) btn-info @else btn-dark @endif btn-sm add_time a-schedule{{  $day->id .''. $lecture_time->id }}"></a> --}}
                          <a target="_blank" class="sp-timetable-lesson btn
                                  {{ $background }}
                              btn-sm add_time "
                              @if( $passToStream && $room_id != "" &&  $go_to_google)
                              href="{{ route('dashboard.students.room.go_to_stream',['scheduler_id' => $lesson_time_id,'day_id' => $lesson_time->day_id,'lecture_time_id' =>$lecture_time->id ,'room_id' => $room_id,'student_id' => $student->id]) }}"
                              @endif
                              title="{{ $title }}" rel="noopener">

                              <span class="sp-timetable-subject">{{ $lesson_name2 ?: ($lecture_time->type == 2 ? $lecture_time->name : '—') }}</span>
                              <span class="sp-timetable-teacher">{{ $teacher_name2 }}</span>

                          </a>

                      </td>
                  @endforeach

              </tr>


          @endforeach

  </tbody>
</table>
</div>
</div>
</div>
@endsection
