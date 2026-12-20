<?php
define('ABSPATH', __DIR__);
require __DIR__.'/../vendor/autoload.php';
function add_action(...$args) {}
function get_option($key,$default=false){global $options;return $options[$key]??$default;}
function update_option($key,$value,...$args){global $options;$options[$key]=$value;return true;}
function current_user_can($permission){return true;}
function check_admin_referer($name){}
function wp_unslash($value){return $value;}
function wp_die($error){throw new RuntimeException($error);}
function admin_url($path){return $path;}
function wp_safe_redirect($url){throw new LogicException('saved');}
function verify($ok){if(!$ok)throw new Exception('Webhook regression at line '.debug_backtrace()[0]['line']);}
require __DIR__.'/../includes/stripe-webhook-settings.php';
class WP_Error {public function __construct(public $code,...$args){}}
class WP_REST_Response {public function __construct(public $data,...$args){}}
$source=file_get_contents(__DIR__.'/../puzzlepath-booking.php');
verify(!str_contains($source,"register_setting('puzzlepath_stripe_settings', 'puzzlepath_stripe_webhook_secret'"));
$start=strpos($source,'        public function handle_webhook(');
$end=strpos($source,'        public function send_confirmation_email',$start);
class MockPayments {
    public $calls=0;
    function reconcile_payment_intent(...$args){$this->calls++;return ['result'=>'paid'];}
}
eval('class TestWebhook extends MockPayments {'.substr($source,$start,$end-$start).'}');
class Delivery {
    public $signature;
    public $body;
    function __construct($secret,$created,$live=true){
        $this->body=json_encode(['object'=>'event','livemode'=>$live,'created'=>$created,
            'type'=>'payment_intent.succeeded','data'=>['object'=>['id'=>'pi_example']]]);
        $t=time();
        $this->signature="t=$t,v1=".hash_hmac('sha256',$t.'.'.$this->body,$secret);
    }
    function get_body(){return $this->body;}
    function get_header($key){return $this->signature;}
}
$service=new TestWebhook();
$key='whsec_'.bin2hex(random_bytes(20));
$options=['puzzlepath_stripe_test_mode'=>false];
verify($service->handle_webhook(new Delivery($key,time()))->code==='webhook_unconfigured');
$options['puzzlepath_stripe_webhook_secret']='legacy';
verify(puzzlepath_webhook_config()['secret']==='legacy');
foreach(['','sk_live_invalid',[]] as $invalid){
    $_POST=['signing_secret'=>$invalid];
    try{puzzlepath_save_webhook();}catch(RuntimeException $e){}
    verify(puzzlepath_webhook_config()['secret']==='legacy');
}
$_POST=['signing_secret'=>$key,'hold_earlier'=>1];
try{puzzlepath_save_webhook();}catch(LogicException $e){}
verify(puzzlepath_webhook_config()['secret']===$key);
verify($service->handle_webhook(new Delivery('wrong',time()))->code==='invalid_signature');
verify($service->handle_webhook(new Delivery($key,time(),false))->code==='wrong_mode');
verify($service->handle_webhook(new Delivery($key,time()-3600))->data['status']==='held_for_manual_review');
verify($service->calls===0);
$service->handle_webhook(new Delivery($key,time()));
verify($service->calls===1);
$options['puzzlepath_stripe_test_mode']=true;
verify(puzzlepath_webhook_config()['secret']!==$key);
echo "PASS: Stripe SDK signature verification, secret preservation, mode isolation and retry hold.\n";
