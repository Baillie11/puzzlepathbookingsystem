<?php
// Execute the real save handler with WordPress stubs and an isolated in-memory database.
$source = file_get_contents(__DIR__.'/../puzzlepath-booking.php');
$start = strpos($source, 'function puzzlepath_save_clue_ajax()');
$end = strpos($source, "add_action('wp_ajax_save_clue'", $start);
eval(substr($source, $start, $end-$start));
class Response extends Exception { public $ok; function __construct($ok) {$this->ok=$ok;} }
function current_user_can($cap) {return true;}
function wp_verify_nonce($v,$action) {return true;}
function sanitize_text_field($v) {return trim(strip_tags($v));}
function sanitize_textarea_field($v) {return $v;}
function wp_unslash($v) {return stripslashes($v);}
function wp_send_json_error($v) {throw new Response(false);}
function wp_send_json_success($v) {throw new Response(true);}
function check($ok,$message) {if (!$ok) throw new RuntimeException($message);}
class FixtureDatabase {
    public $prefix='fixture_'; public $last_error=''; public $pdo; public $writes=[];
    function __construct() {
        $this->pdo=new PDO('sqlite::memory:');
        $this->pdo->exec('CREATE TABLE fixture_pp_clues (id INTEGER PRIMARY KEY, required_answer TEXT)');
        $this->pdo->exec('INSERT INTO fixture_pp_clues VALUES (501,NULL),(502,NULL)');
    }
    function get_var($sql) {return 'fixture_pp_clues';}
    function update($table,$data,$where) {
        check($table==='fixture_pp_clues' && $where===['id'=>501], 'Unexpected table/row write');
        $this->writes[]=[$table,$data,$where];
        if(array_key_exists('required_answer',$data)) {
            $s=$this->pdo->prepare('UPDATE fixture_pp_clues SET required_answer=? WHERE id=?');
            $s->execute([$data['required_answer'],$where['id']]);
        }
        return 1;
    }
}
$wpdb=new FixtureDatabase;
$_POST=['clue_id'=>501,'nonce'=>'fixture','clue_order'=>1,'title'=>'Fixture','clue_text'=>'Fixture',
    'task_description'=>'','hint_text'=>'','answer'=>'Reference','latitude'=>'','longitude'=>'','geofence_radius'=>'','image_url'=>''];
function saveFixture() {try {puzzlepath_save_clue_ajax();} catch(Response $r) {check($r->ok,'Save failed');}}
saveFixture();
check($wpdb->pdo->query('SELECT required_answer FROM fixture_pp_clues WHERE id=501')->fetchColumn()===null,'Omitted field was populated');
$_POST['required_answer']=addslashes("Reader's answer");saveFixture();
check($wpdb->pdo->query('SELECT required_answer FROM fixture_pp_clues WHERE id=501')->fetchColumn()==="Reader's answer",'Explicit answer did not persist');
$_POST['required_answer']='0';saveFixture();
check($wpdb->pdo->query('SELECT required_answer FROM fixture_pp_clues WHERE id=501')->fetchColumn()==='0','Zero answer lost');
check($wpdb->pdo->query('SELECT required_answer FROM fixture_pp_clues WHERE id=502')->fetchColumn()===null,'Unrelated clue changed');
check(count($wpdb->writes)===3,'Unexpected write count');
echo "PASS: real save handler persists explicit Required Answer, preserves omitted NULL, no other table/row writes (isolated SQLite fixture).\n";
