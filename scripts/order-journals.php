<?php
/**
 * Порядок серий на портале: nt, psh, el.
 *   php tools/order-journals.php
 */
require(dirname(__FILE__) . '/bootstrap.php');

use Illuminate\Support\Facades\DB;

foreach (['nt' => 1, 'psh' => 2, 'el' => 3] as $path => $seq) {
    $n = DB::table('journals')->where('path', $path)->update(['seq' => $seq]);
    echo "{$path}: seq {$seq}" . ($n ? '' : ' (без изменений)') . "\n";
}
