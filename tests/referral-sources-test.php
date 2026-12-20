<?php
require __DIR__ . '/repeat-hunter-test.php';

class SourceDatabase extends RepeatDatabase {
    public $writes = 0;
    function insert($table, $row) {
        ++$this->writes;
        return parent::insert($table, $row);
    }
    function query($query) { return 1; }
    function get_row($query) {
        if (strpos($query[0], 'pp_bookings') !== false) return (object)$this->booking;
        return parent::get_row($query);
    }
}

$free = strpos($source, 'private function process_free_booking(');
$stop = strpos($source, 'private function generate_unique_booking_code(', $free);
eval('class SourceCheckout {'.substr($source,$start,$end-$start).substr($source,$free,$stop-$free).'
    function get_stripe_keys(){return ["secret"=>"fixture"];}
    function generate_unique_booking_code($event){return "TEST";}
    function send_confirmation_email(...$args){return true;}
}');

$wpdb = new SourceDatabase;
$tags = ['partner_id'=>'club','utm_campaign'=>'winter','qr_id'=>'q1','platform'=>'example'];
rhCheck(count(puzzlepath_sources()) === 8, 'Source count');
foreach ([19.95, 0] as $price) {
    $wpdb->event->price = $price;
    foreach (array_merge([null, 'bad'], array_keys(puzzlepath_sources())) as $choice) {
        $fields = ['name'=>'Test','email'=>'test@example.test','event_id'=>23,'tickets'=>1,'attribution'=>$tags];
        if ($choice !== null) $fields['referral_source'] = $choice;
        $before = $wpdb->writes;
        $result = (new SourceCheckout)->create_payment_intent(new RepeatRequest($fields));
        rhCheck($result instanceof WP_REST_Response && $wpdb->writes === $before + 1, 'Single insert');
        rhCheck($wpdb->booking['referral_source'] === ($choice === 'bad' ? null : $choice), 'Source');
        rhCheck(json_decode($wpdb->booking['attribution'], true) == $tags, 'Tags');
    }
}
$import = puzzlepath_source_fields([], true);
rhCheck($import['referral_source'] === null && json_decode($import['attribution'])->origin === 'Rezdy', 'Import');
echo "PASS: checkout sources, automatic fields, single inserts and Rezdy mapping.\n";
class SourceSchemaFixture {
    public $prefix = 'sample_';
    public $changes = [];
    function get_col($sql) { return ['id', 'referral_source']; }
    function query($sql) { $this->changes[] = $sql; return 0; }
}
function update_option($key, $value) { $GLOBALS['schemaReady'] = $value; }
$wpdb = new SourceSchemaFixture;
$schemaReady = false;
rhCheck(puzzlepath_source_fields($fields) === [], 'Pre-upgrade fallback');
puzzlepath_upgrade_sources();
puzzlepath_upgrade_sources();
rhCheck($wpdb->changes === ['ALTER TABLE sample_pp_bookings ADD COLUMN attribution text NULL DEFAULT NULL'], 'Resumable migration');
