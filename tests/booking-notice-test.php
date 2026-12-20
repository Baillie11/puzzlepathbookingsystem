<?php
define('ABSPATH', __DIR__);
require __DIR__.'/../includes/booking-notice.php';
function add_action($hook,$cb){global $callbacks;$callbacks[$hook][]=$cb;}
function sanitize_text_field($v){return strip_tags($v);}
function wp_mail(...$args){global $mail;$mail[]=$args;return true;}
$wpdb=new class {
    public $prefix='wp_';
    function prepare($sql,$id){return $id;}
    function get_row($id){
        if ($id===6) return null;
        return (object)['payment_status'=>['','paid','unpaid','pending','free','cancelled'][$id],
        'customer_name'=>'Alex Example','location'=>'Bribie Island','booking_date'=>'2026-12-20',
        'booking_code'=>'BRI123','event_date'=>'2027-01-12'];
    }
};
foreach ([0,1,2,3,4,5,5,6] as $id) puzzlepath_queue_booking_notice($id);
foreach ($callbacks['shutdown'] as $cb) $cb();
if(count($mail)!==5) throw new Exception('Count');
foreach ($mail as $index=>[$to,$subject,$body]){
    if($to!=='andrewgbaillie@hotmail.com') throw new Exception('Recipient');
    foreach(['Alex Example','Bribie Island','20 December 2026','12 January 2027','BRI123','#'.($index+1)] as $value)
        if(!str_contains($body,$value)) throw new Exception($value);
}
echo "Passed notice checks\n";
