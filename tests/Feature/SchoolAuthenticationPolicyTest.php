<?php

namespace Tests\Feature;

use App\Services\SchoolRememberDevices as Devices;
use App\Services\SchoolSessionPolicy as Policy;
use App\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Tests\TestCase;

/** @runTestsInSeparateProcesses @preserveGlobalState disabled */
class SchoolAuthenticationPolicyTest extends TestCase
{
    public function createApplication()
    {
        if (!getenv('ALADHAM_AUTH_TEST_DB')) return parent::createApplication();
        $name=getenv('ALADHAM_AUTH_TEST_DB');$root=getenv('ALADHAM_TEST_STORAGE');
        if (!preg_match('/^aladham_auth_test_[a-f0-9]{16}$/D',$name)
            || !preg_match('/^aladham-gradebook-2a-[a-f0-9]{32}$/D',basename($root))
            || json_decode(file_get_contents($root.'/auth-identity.json'),true)!==['database'=>$name,'project'=>realpath(getcwd())]) {
            throw new \RuntimeException('Unsafe authentication fixture.');
        }
        $app=require getcwd().'/bootstrap/app.php';$app->useStoragePath($root);
        $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        if (DB::getDriverName()!=='mysql'||DB::selectOne('SELECT DATABASE() AS db')->db!==$name
            || !in_array(config('database.connections.mysql.host'),['127.0.0.1','localhost'],true)) throw new \RuntimeException('Unsafe fixture connection.');
        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::getDriverName()==='sqlite') $this->assertSame(':memory:',DB::connection()->getDatabaseName());
        else {
            $this->assertSame(getenv('ALADHAM_AUTH_TEST_DB'),DB::connection()->getDatabaseName());
            Schema::disableForeignKeyConstraints();
            foreach (DB::select('SHOW TABLES') as $table) Schema::drop(array_values((array)$table)[0]);
            Schema::enableForeignKeyConstraints();
        }
        config(['school_auth.enabled'=>true,'session.lifetime'=>10080,'session.driver'=>'array','cache.default'=>'array','app.debug'=>false,
            'logging.channels.single.path'=>storage_path('logs/laravel.log')]);
        app()->setLocale('ar');Carbon::setTestNow(Carbon::parse('2026-12-03 08:00:00','UTC'));
        Schema::create('users',function($t){$t->bigIncrements('id');$t->string('name');$t->string('email')->unique();$t->string('password');
            $t->string('type');$t->integer('student_id')->nullable();$t->integer('teacher_id')->nullable();$t->integer('role_id')->nullable();
            $t->rememberToken();$t->string('view_password')->nullable();$t->boolean('complaint_officer_active')->default(true);$t->integer('complaint_auth_version')->default(1);$t->timestamps();});
        Schema::create('students',function($t){$t->increments('id');$t->string('lifecycle_status')->default('active');$t->timestamps();});
        Schema::create('teachers',function($t){$t->increments('id');$t->integer('active')->default(0);$t->timestamps();});
        Schema::create('student_fcm_tokens',function($t){$t->increments('id');$t->integer('s_fk');});
        DB::table('students')->insert(['id'=>41]);DB::table('teachers')->insert(['id'=>166]);
        require_once database_path('migrations/2026_12_03_000001_create_school_remember_device_registry.php');
        (new \CreateSchoolRememberDeviceRegistry())->up();
        View::composer('website.layouts.auth',function($view){$view->setPath(__DIR__.'/../Fixtures/gradebook-layout.blade.php');});
        Route::middleware('web')->get('/auth-fixture',function(){
            return response()->json(['id'=>Auth::id()],Auth::check()?200:401);
        });
        Route::middleware(['web','rolestudent'])->get('/auth-fixture/student/{student_id}',function(){return 'own';});
    }

    protected function tearDown(): void { Carbon::setTestNow();parent::tearDown(); }

    private function account($type=0)
    {
        return User::create(['name'=>'Disposable fixture','email'=>'role'.$type.'@example.test','password'=>bcrypt('fixture-password'),
            'type'=>(string)$type,'student_id'=>$type==0?41:null,'teacher_id'=>$type==1?166:null])->fresh();
    }

    private function signIn(User $user, $remember=false)
    {
        return $this->post('/login1',['email'=>$user->email,'password'=>'fixture-password','remember'=>$remember?'1':'0','login_locale'=>'ar']);
    }

    private function freshBrowser($cookie=null)
    {
        foreach (Cookie::getQueuedCookies() as $c) Cookie::unqueue($c->getName(),$c->getPath());
        $this->defaultCookies=[];$this->unencryptedCookies=[];
        $this->app->instance('session',new \Illuminate\Session\SessionManager($this->app));
        $this->app->forgetInstance('session.store');
        $this->app['redirect']->setSession($this->app['session.store']);
        Auth::swap(new \Illuminate\Auth\AuthManager($this->app));
        if ($cookie) $this->withUnencryptedCookie(app(Policy::class)->cookieName(),$cookie->getValue());
    }

    private function rememberedCookie($response)
    {
        foreach($response->headers->getCookies() as $c) if($c->getName()===app(Policy::class)->cookieName()&&$c->getExpiresTime()>Carbon::now()->timestamp) return $c;
        $this->fail('Missing remembered-device cookie.');
    }

    public function test_all_role_boundaries_and_activity_renewal()
    {
        foreach ([0=>10080,1=>10080,2=>720,8=>720,3=>120,4=>120,5=>120,6=>120,7=>120] as $role=>$minutes) {
            $user=$this->account($role);$base=Carbon::now()->timestamp;
            foreach ([$minutes*60-1=>200,$minutes*60=>401] as $elapsed=>$status) {
                $this->freshBrowser();$this->actingAs($user);
                $this->withSession([Policy::KEY=>['user_id'=>$user->id,'role'=>(string)$role,'security'=>app(Devices::class)->securityHash($user),'last_activity'=>$base]]);
                Carbon::setTestNow(Carbon::createFromTimestampUTC($base+$elapsed));
                $this->get('/auth-fixture')->assertStatus($status);
            }
            $this->freshBrowser();$this->actingAs($user);Carbon::setTestNow(Carbon::createFromTimestampUTC($base));
            $this->withSession([Policy::KEY=>['user_id'=>$user->id,'security'=>app(Devices::class)->securityHash($user),'last_activity'=>$base]]);
            Carbon::setTestNow(Carbon::createFromTimestampUTC($base+$minutes*60-1));$this->get('/auth-fixture')->assertOk();
            Carbon::setTestNow(Carbon::createFromTimestampUTC($base+$minutes*60+60));$this->get('/auth-fixture')->assertOk();
            $this->assertSame($minutes,app(Policy::class)->minutes($role));
        }
    }

    public function test_opt_in_and_privileged_crafted_requests_never_get_native_remember_me()
    {
        foreach ([0,1,2,8,3,4,5,6,7] as $type) {
            $this->freshBrowser();$user=$this->account($type);
            $this->signIn($user,true)->assertRedirect();$this->assertAuthenticatedAs($user);
            $this->assertSame(in_array($type,[0,1],true)?1:0,DB::table(Devices::DEVICES)->where('user_id',$user->id)->count());
            $this->assertNull($user->fresh()->remember_token);
        }
        $this->freshBrowser();$user=User::where('type','0')->first();$this->signIn($user,false)->assertRedirect();
        $this->assertSame(1,DB::table(Devices::DEVICES)->where('user_id',$user->id)->count());
    }

    public function test_hashes_fixed_deadline_rotation_and_server_expiry_even_for_active_sessions()
    {
        $user=$this->account();$response=$this->signIn($user,true)->assertRedirect();$cookie=$this->rememberedCookie($response);
        $row=DB::table(Devices::DEVICES)->first();$expiry=$cookie->getExpiresTime();
        $this->assertSame(30*86400,$expiry-Carbon::now()->timestamp);
        $this->assertSame(64,strlen($row->token_hash));$this->assertStringNotContainsString($row->token_hash,$cookie->getValue());
        $this->assertTrue($cookie->isHttpOnly());$this->assertSame('lax',$cookie->getSameSite());
        $this->freshBrowser($cookie);Carbon::setTestNow(Carbon::now()->addDays(8));
        $restored=$this->get('/auth-fixture')->assertOk()->assertJsonPath('id',$user->id);$newCookie=$this->rememberedCookie($restored);
        $this->assertSame($expiry,$newCookie->getExpiresTime());
        $this->assertNotSame($row->token_hash,DB::table(Devices::DEVICES)->value('token_hash'));
        $this->assertSame(1,DB::table(Devices::SPENT)->count());
        Carbon::setTestNow(Carbon::createFromTimestampUTC($expiry-1));
        $this->withSession([Policy::KEY.'.last_activity'=>Carbon::now()->timestamp]);$this->get('/auth-fixture')->assertOk();
        Carbon::setTestNow(Carbon::createFromTimestampUTC($expiry));$this->get('/auth-fixture')->assertStatus(401);
        $this->freshBrowser($newCookie);$this->get('/auth-fixture')->assertStatus(401);
    }

    public function test_replay_revokes_only_that_device_and_concurrent_duplicate_never_authenticates()
    {
        $user=$this->account();$service=app(Devices::class);$one=$service->issue($user);$two=$service->issue($user);
        $rotated=$service->consume($one['cookie']);$this->assertSame('ok',$rotated['status']);
        $this->assertSame('retry',$service->consume($one['cookie'])['status']);
        $this->assertTrue($service->validSession($one['id'],$user));
        Carbon::setTestNow(Carbon::now()->addSeconds(11));
        $this->assertSame('invalid',$service->consume($one['cookie'])['status']);
        $this->assertFalse($service->validSession($one['id'],$user));
        $this->assertSame('ok',$service->consume($two['cookie'])['status']);
        $this->assertSame('invalid',$service->consume($rotated['cookie'])['status']);
    }

    public function test_explicit_logout_and_account_switch_revoke_current_device_only()
    {
        $user=$this->account();$response=$this->signIn($user,true);$cookie=$this->rememberedCookie($response);
        $other=app(Devices::class)->issue($user);$this->post('/logout')->assertRedirect('/');$this->assertGuest();
        $this->assertTrue(app(Devices::class)->validSession($other['id'],$user));
        $this->freshBrowser($cookie);$this->get('/auth-fixture')->assertStatus(401);
        $this->freshBrowser();$this->signIn($user,true);$id=DB::table(Devices::DEVICES)->max('id');
        $teacher=$this->account(1);$this->signIn($teacher,false);$this->assertAuthenticatedAs($teacher);
        $this->assertNotNull(DB::table(Devices::DEVICES)->where('id',$id)->value('revoked_at'));
        $this->assertTrue(app(Devices::class)->validSession($other['id'],$user));
    }

    public function test_security_changes_and_archival_revoke_all_affected_grants()
    {
        $user=$this->account();$service=app(Devices::class);
        foreach (['password','email','type','role_id'] as $field) {
            $user=$user->fresh();$grant=$service->issue($user);
            $user->$field=$field==='password'?bcrypt('changed'):($field==='email'?'changed@example.test':($field==='type'?'1':9));
            if($field==='type')$user->teacher_id=166;
            $user->save();$this->assertNotNull(DB::table(Devices::DEVICES)->where('id',$grant['id'])->value('revoked_at'));
        }
        $grant=$service->issue($user->fresh());$teacher=\App\Teacher::find(166);$teacher->active=1;$teacher->save();
        $this->assertSame('invalid',$service->consume($grant['cookie'])['status']);
        $user->type='0';$user->save();$grant=$service->issue($user->fresh());
        $student=\App\Student::find(41);$student->lifecycle_status='archived';$student->save();
        $this->assertSame('invalid',$service->consume($grant['cookie'])['status']);
    }

    public function test_cross_student_denial_keeps_session_and_does_not_reveal_existence()
    {
        $user=$this->account();$this->signIn($user,false);
        foreach([42,999999]as$id){$this->get('/auth-fixture/student/'.$id)->assertForbidden();$this->assertAuthenticatedAs($user);}
        $this->get('/auth-fixture/student/41')->assertOk();
    }

    public function test_invalid_disabled_and_missing_accounts_have_generic_feedback_and_no_password_flash()
    {
        $user=$this->account();$messages=[];
        foreach ([$user->email,'missing@example.test'] as $email) {
            $r=$this->post('/login1',['email'=>$email,'password'=>'wrong','login_locale'=>'en'])->assertRedirect('/en/adh-login')->assertSessionHasErrors('email');
            $messages[]=$this->app['session.store']->get('errors')->first('email');$this->assertFalse($this->app['session.store']->hasOldInput('password'));
        }
        $student=\App\Student::find(41);$student->lifecycle_status='archived';$student->save();
        $this->signIn($user)->assertSessionHasErrors('email');$this->assertGuest();
        $this->assertSame($messages[0],$messages[1]);
        $this->post('/login1',['login_locale'=>'ar'])->assertSessionHasErrors(['email','password']);
        $this->assertSame(0,DB::table(Devices::DEVICES)->count());
    }

    public function test_missing_registry_fails_safely_and_feature_off_never_reads_it()
    {
        $user=$this->account();Schema::drop(Devices::SPENT);Schema::drop(Devices::DEVICES);
        $before=DB::table('users')->get()->toJson();$this->signIn($user,true)->assertSessionHasErrors('email');$this->assertGuest();
        $this->assertSame($before,DB::table('users')->get()->toJson());
        config(['school_auth.enabled'=>false]);$this->signIn($user,false)->assertRedirect('/SMARMANger/dashboard/student');
        $this->assertAuthenticatedAs($user);
    }

    public function test_rotation_race_response_sets_no_authentication_cookie()
    {
        $user=$this->account();$response=$this->signIn($user,true);$old=$this->rememberedCookie($response);
        $this->freshBrowser($old);$this->get('/auth-fixture')->assertOk();
        $this->freshBrowser($old);$retry=$this->get('/auth-fixture')->assertStatus(409);$this->assertGuest();
        foreach($retry->headers->getCookies() as$c) {
            $this->assertNotContains($c->getName(),[config('session.cookie'),app(Policy::class)->cookieName()]);
        }
    }

    public function test_role_cookies_survive_browser_restart_but_are_not_remember_tokens()
    {
        foreach([0=>10080,1=>10080,2=>720,8=>720,3=>120]as$type=>$minutes) {
            $this->freshBrowser();$user=$this->account($type);$r=$this->signIn($user,false);
            $cookies=array_filter($r->headers->getCookies(),function($c){return$c->getName()===config('session.cookie');});
            $this->assertCount(1,$cookies);$cookie=array_values($cookies)[0];
            $this->assertSame($minutes*60,$cookie->getExpiresTime()-Carbon::now()->timestamp);
            $this->assertTrue($cookie->isHttpOnly());$this->assertSame('lax',$cookie->getSameSite());
        }
        $this->assertSame(0,DB::table(Devices::DEVICES)->count());
    }

    public function test_legacy_file_sessions_transition_without_resurrecting_expired_sessions_and_gc_uses_ceiling()
    {
        $user=$this->account();$dir=storage_path('framework/auth-file-fixture');mkdir($dir,0700,true);
        foreach([119=>200,121=>401]as$age=>$status) {
            $this->freshBrowser();config(['session.driver'=>'file','session.files'=>$dir]);
            $this->app->instance('session',new \Illuminate\Session\SessionManager($this->app));$this->app->forgetInstance('session.store');
            $this->app['redirect']->setSession($this->app['session.store']);Auth::swap(new \Illuminate\Auth\AuthManager($this->app));
            $id=bin2hex(random_bytes(20));$file=$dir.'/'.$id;
            $handler=new \Illuminate\Session\FileSessionHandler(new \Illuminate\Filesystem\Filesystem(),$dir,10080);
            $handler->write($id,serialize([Auth::guard('web')->getName()=>$user->id,'_token'=>'fixture-csrf']));
            touch($file,Carbon::now()->timestamp-$age*60);clearstatcache();
            $this->withCookie(config('session.cookie'),$id)->get('/auth-fixture')->assertStatus($status);
        }
        // Use real wall-clock mtimes for Symfony Finder's GC, only in this owned directory.
        $fs=new \Illuminate\Filesystem\Filesystem();$handler=new \Illuminate\Session\FileSessionHandler($fs,$dir,10080);
        $old=bin2hex(random_bytes(20));$valid=bin2hex(random_bytes(20));$handler->write($old,'fixture');$handler->write($valid,'fixture');
        touch($dir.'/'.$old,time()-10081*60);touch($dir.'/'.$valid,time()-721*60);clearstatcache();$handler->gc(10080*60);
        $this->assertFileNotExists($dir.'/'.$old);$this->assertFileExists($dir.'/'.$valid);
    }

    public function test_stale_csrf_preserves_only_email_and_language_without_authentication_or_replay()
    {
        $user=$this->account();
        $csrf=new class($this->app,$this->app['encrypter']) extends \App\Http\Middleware\VerifyCsrfToken {
            protected function runningUnitTests() {return false;}
        };
        $this->app->instance(\App\Http\Middleware\VerifyCsrfToken::class,$csrf);
        foreach(['ar','en']as$locale) {
            $this->withSession(['_token'=>'current-fixture']);
            $this->post('/login1',['_token'=>'stale-fixture','email'=>$user->email,'password'=>'fixture-password','login_locale'=>$locale])
                ->assertRedirect('/'.$locale.'/adh-login')->assertSessionHasErrors('session');
            $this->assertSame($user->email,$this->app['session.store']->getOldInput('email'));
            $this->assertFalse($this->app['session.store']->hasOldInput('password'));$this->assertGuest();
        }
        $this->withSession(['_token'=>'current-fixture']);
        $this->postJson('/login1',['_token'=>'stale-fixture'])->assertStatus(419);$this->assertGuest();
        $this->withSession(['_token'=>'current-fixture']);
        $this->post('/login1',['_token'=>'current-fixture','email'=>$user->email,'password'=>'fixture-password'])
            ->assertRedirect('/SMARMANger/dashboard/student');$this->assertAuthenticatedAs($user);
    }

    public function test_rate_limiting_and_malformed_credentials_are_localized_and_safe()
    {
        $user=$this->account();
        $this->post('/login1',['email'=>['malformed'],'password'=>'wrong','login_locale'=>'ar'])->assertSessionHasErrors('email');
        $this->assertFalse($this->app['session.store']->hasOldInput('email'));
        for($i=0;$i<5;$i++)$this->postJson('/login1',['email'=>$user->email,'password'=>'wrong','login_locale'=>'en'])->assertStatus(422);
        $this->postJson('/login1',['email'=>$user->email,'password'=>'fixture-password','login_locale'=>'en'])->assertStatus(429);
        $this->assertGuest();$this->assertSame(0,DB::table(Devices::DEVICES)->count());
    }

    public function test_arabic_and_english_real_login_view_support_link_and_opt_in_default()
    {
        foreach(['ar','en']as$locale) {
            app()->setLocale($locale);
            $html=view('website.login',['errors'=>new \Illuminate\Support\ViewErrorBag()])->render();
            $dom=new \DOMDocument();$previous=libxml_use_internal_errors(true);$dom->loadHTML('<?xml encoding="UTF-8">'.$html);libxml_clear_errors();libxml_use_internal_errors($previous);$xp=new \DOMXPath($dom);
            $this->assertSame(1,$xp->query('//input[@name="remember" and not(@checked)]')->length);
            $this->assertSame(1,$xp->query('//a[@href="https://wa.me/963940501503" and @rel="noopener noreferrer" and @referrerpolicy="no-referrer"]')->length);
            $this->assertStringContainsString(__('auth.support_title'),$html);
            $this->assertSame($locale==='ar'?'تذكرني':'Remember me',trim($xp->query('//label[@for="school_login_remember"]')->item(0)->textContent));
            $this->assertSame(0,$xp->query('//*[@id="school_login_remember_hint" or (@name="remember" and @aria-describedby)]')->length);
            $this->assertSame($locale==='ar'?'التواصل مع الدعم الفني':'Contact Technical Support',trim($xp->query('//a[@href="https://wa.me/963940501503"]')->item(0)->textContent));
            $this->assertStringNotContainsString('password=', $html);
        }
        config(['school_auth.enabled'=>false]);$html=view('website.login',['errors'=>new \Illuminate\Support\ViewErrorBag()])->render();
        $this->assertStringNotContainsString('name="remember"',$html);$this->assertStringNotContainsString('wa.me/',$html);
    }

    public function test_registry_migration_is_registered_once_and_cannot_drop_populated_authentication_history()
    {
        $before=DB::table('students')->get()->toJson();$migration=new \CreateSchoolRememberDeviceRegistry();$migration->down();
        $args=['--path'=>'database/migrations/2026_12_03_000001_create_school_remember_device_registry.php','--force'=>true];
        $this->assertSame(0,\Artisan::call('migrate',$args));$this->assertSame(0,\Artisan::call('migrate',$args));
        $this->assertSame(1,DB::table('migrations')->where('migration','2026_12_03_000001_create_school_remember_device_registry')->count());
        $this->assertSame($before,DB::table('students')->get()->toJson());
        app(Devices::class)->issue($this->account());
        try{$migration->down();$this->fail('Populated registry must not be dropped.');}catch(\RuntimeException$e){$this->assertStringContainsString('retained',$e->getMessage());}
        $this->assertSame(1,DB::table(Devices::DEVICES)->count());
    }

    public function test_transaction_rollback_leaves_no_grant_and_unknown_token_does_not_revoke_known_device()
    {
        $user=$this->account();$s=app(Devices::class);
        DB::beginTransaction();$s->issue($user);DB::rollBack();$this->assertSame(0,DB::table(Devices::DEVICES)->count());
        $g=$s->issue($user);$selector=explode(':',$g['cookie'])[0];
        $originalHash=DB::table(Devices::DEVICES)->value('token_hash');
        DB::beginTransaction();$this->assertSame('ok',$s->consume($g['cookie'])['status']);DB::rollBack();
        $this->assertSame($originalHash,DB::table(Devices::DEVICES)->value('token_hash'));
        $this->assertSame(0,DB::table(Devices::SPENT)->count());
        $this->assertSame('invalid',$s->consume($selector.':'.str_repeat('f',64))['status']);
        $this->assertTrue($s->validSession($g['id'],$user));
        foreach(['','invalid',[],str_repeat('a',32).':too-short']as$cookie)$this->assertSame('invalid',$s->consume($cookie)['status']);
    }

    public function test_real_mariadb_rotation_serializes_concurrent_recall()
    {
        if(DB::getDriverName()!=='mysql'){$this->markTestSkipped('Covered by the disposable MariaDB runner.');}
        $user=$this->account();$g=app(Devices::class)->issue($user);$children=[];
        for($i=0;$i<2;$i++) {
            $process=proc_open([PHP_BINARY,base_path('tests/Integration/school-remember-worker.php')],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,base_path());
            $this->assertTrue(is_resource($process));fwrite($pipes[0],json_encode(['cookie'=>$g['cookie'],'now'=>Carbon::now()->timestamp]));fclose($pipes[0]);$children[]=[$process,$pipes];
        }
        $statuses=[];foreach($children as[$process,$pipes]){$result=stream_get_contents($pipes[1]);$errors=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$this->assertSame(0,proc_close($process),$errors);$statuses[]=json_decode($result,true)['status'];}
        sort($statuses);$this->assertSame(['ok','retry'],$statuses);
        $this->assertSame(1,DB::table(Devices::SPENT)->count());$this->assertTrue(app(Devices::class)->validSession($g['id'],$user));
    }

    public function test_configuration_cache_isolated_activation_changes_only_policy_and_retention()
    {
        $path=str_replace('\\','/',storage_path('framework/cache/auth-configuration-fixture.php'));
        if(DIRECTORY_SEPARATOR==='\\')$path=substr($path,2);
        $oldCache=getenv('APP_CONFIG_CACHE');$oldFlag=getenv('SCHOOL_AUTH_V2_ENABLED');
        $oldEnv=$_ENV;$oldServer=$_SERVER;
        try {
            putenv('APP_CONFIG_CACHE='.$path);putenv('SCHOOL_AUTH_V2_ENABLED=false');
            $_ENV['APP_CONFIG_CACHE']=$path;$_SERVER['APP_CONFIG_CACHE']=$path;
            $_ENV['SCHOOL_AUTH_V2_ENABLED']='false';$_SERVER['SCHOOL_AUTH_V2_ENABLED']='false';
            $this->assertSame(0,\Artisan::call('config:cache'));$before=require $this->app->getCachedConfigPath();
            putenv('SCHOOL_AUTH_V2_ENABLED=true');$_ENV['SCHOOL_AUTH_V2_ENABLED']='true';$_SERVER['SCHOOL_AUTH_V2_ENABLED']='true';
            $this->assertSame(0,\Artisan::call('config:cache'));$after=require $this->app->getCachedConfigPath();
            $this->assertFalse($before['school_auth']['enabled']);$this->assertTrue($after['school_auth']['enabled']);
            $this->assertSame(10080,$after['session']['lifetime']);
            unset($before['school_auth']['enabled'],$after['school_auth']['enabled'],$before['session']['lifetime'],$after['session']['lifetime']);
            $this->assertSame($before,$after);
            $fresh=require base_path('bootstrap/app.php');$fresh->useStoragePath(storage_path());$fresh->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
            $this->assertTrue($fresh->configurationIsCached());$this->assertTrue($fresh['config']->get('school_auth.enabled'));
            $this->assertSame(720,$fresh->make(Policy::class)->minutes('2'));
        } finally {
            if(is_file($path))unlink($path);
            putenv($oldCache===false?'APP_CONFIG_CACHE':'APP_CONFIG_CACHE='.$oldCache);
            putenv($oldFlag===false?'SCHOOL_AUTH_V2_ENABLED':'SCHOOL_AUTH_V2_ENABLED='.$oldFlag);
            $_ENV=$oldEnv;$_SERVER=$oldServer;
        }
    }

    public function test_native_recaller_is_ignored_and_storage_outage_does_not_deliver_a_usable_grant()
    {
        $user=$this->account();$native=Auth::guard('web')->getRecallerName();
        $this->withCookie($native,'legacy-unbounded-cookie')->get('/auth-fixture')->assertStatus(401);
        $this->assertSame(0,DB::table(Devices::DEVICES)->count());
        $handler=new class(10080) extends \Illuminate\Session\ArraySessionHandler {
            public function write($id,$data){throw new \RuntimeException('Deliberate fixture failure');}
        };
        $this->app['session']->extend('failing-fixture',function()use($handler){return$handler;});
        config(['session.driver'=>'failing-fixture']);$store=$this->app['session']->driver();$this->app->instance('session.store',$store);
        Auth::swap(new \Illuminate\Auth\AuthManager($this->app));$this->app['redirect']->setSession($store);
        $r=$this->signIn($user,true)->assertStatus(503);
        $this->assertSame(1,DB::table(Devices::DEVICES)->count());
        $this->assertNotNull(DB::table(Devices::DEVICES)->value('revoked_at'));
        foreach($r->headers->getCookies()as$c)if($c->getName()===app(Policy::class)->cookieName())$this->assertLessThan(Carbon::now()->timestamp,$c->getExpiresTime());
        $r->assertDontSee('Deliberate fixture failure');
    }

    public function test_full_login_layout_is_responsive_fixture_ready_in_both_languages()
    {
        foreach(['school_data','footer_website']as$table)Schema::create($table,function($t){$t->increments('id');});
        View::composer('website.layouts.auth',function($view){$view->setPath(resource_path('views/website/layouts/auth.blade.php'));});
        foreach(['ar','en']as$locale) {
            app()->setLocale($locale);$html=view('website.login',['errors'=>new \Illuminate\Support\ViewErrorBag()])->render();
            $this->assertStringContainsString('dir="'.($locale==='ar'?'rtl':'ltr').'"',$html);
            $this->assertStringContainsString('school-login-policy.css',$html);
            $target=getenv('ALADHAM_AUTH_UI_EVIDENCE');
            if($target) {
                if(realpath($target)!==realpath(storage_path()))throw new \RuntimeException('Unsafe UI fixture output.');
                $html=preg_replace('#<script\b[^>]*>.*?</script>#is','',$html);
                $public='file:///'.str_replace('\\','/',public_path()).'/';
                $html=str_replace(rtrim(config('app.url'),'/').'/', $public,$html);
                file_put_contents($target.'/login-'.$locale.'.html',$html);
            }
        }
    }

    public function test_portal_account_switch_does_not_revoke_another_personal_device()
    {
        $user=$this->account();$this->signIn($user,true);$current=DB::table(Devices::DEVICES)->value('id');
        $other=app(Devices::class)->issue($user);
        $this->post('/complaint-portal/switch-account')->assertRedirect('/complaint-portal/login');$this->assertGuest();
        $this->assertNotNull(DB::table(Devices::DEVICES)->where('id',$current)->value('revoked_at'));
        $this->assertTrue(app(Devices::class)->validSession($other['id'],$user));
    }

    public function test_standard_login_json_success_contract_is_preserved()
    {
        $user=$this->account();$this->postJson('/login',['email'=>$user->email,'password'=>'fixture-password'])->assertStatus(204);
        $this->assertAuthenticatedAs($user);$this->assertSame(0,DB::table(Devices::DEVICES)->count());
    }

    public function test_failure_after_verified_credentials_revokes_undelivered_grant_and_preserves_no_password()
    {
        $user=$this->account();$navigation=\Mockery::mock(\App\Services\SchoolLoginNavigation::class)->makePartial();
        $navigation->shouldReceive('afterLogin')->andThrow(new \RuntimeException('Deliberate fixture routing failure'));
        $this->app->instance(\App\Services\SchoolLoginNavigation::class,$navigation);
        $this->signIn($user,true)->assertSessionHasErrors('email');$this->assertGuest();
        $this->assertSame(1,DB::table(Devices::DEVICES)->count());$this->assertNotNull(DB::table(Devices::DEVICES)->value('revoked_at'));
        $this->assertFalse($this->app['session.store']->hasOldInput('password'));
    }

    public function test_mariadb_revocation_prevents_an_in_flight_recall()
    {
        if(DB::getDriverName()!=='mysql')$this->markTestSkipped('Covered by the disposable MariaDB runner.');
        $user=$this->account();$g=app(Devices::class)->issue($user);
        DB::beginTransaction();DB::table(Devices::DEVICES)->where('id',$g['id'])->lockForUpdate()->first();
        try {
            $process=proc_open([PHP_BINARY,base_path('tests/Integration/school-remember-worker.php')],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,base_path());
            $this->assertTrue(is_resource($process));fwrite($pipes[0],json_encode(['cookie'=>$g['cookie'],'now'=>Carbon::now()->timestamp]));fclose($pipes[0]);
            usleep(150000);app(Devices::class)->revoke($g['id'],$user->id);DB::commit();
            $output=stream_get_contents($pipes[1]);$errors=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
            $this->assertSame(0,proc_close($process),$errors);$this->assertSame('invalid',json_decode($output,true)['status']);
            $this->assertSame(0,DB::table(Devices::SPENT)->count());
        } finally {if(DB::transactionLevel())DB::rollBack();}
    }
}
