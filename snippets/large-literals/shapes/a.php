<?php
final class Row { public function text(string $k): string { return $k; } }
/** @param list<Row> $rows */
function summary(array $rows, bool $full): string
{
    $sum = [];
    $sum['north']['in']['open']['s'] = '';
    $sum['north']['in']['open']['m'] = '';
    $sum['north']['in']['open']['l'] = '';
    $sum['north']['in']['shut']['s'] = '';
    $sum['north']['in']['shut']['m'] = '';
    $sum['north']['in']['shut']['l'] = '';
    $sum['north']['out']['open']['s'] = '';
    $sum['north']['out']['open']['m'] = '';
    $sum['north']['out']['open']['l'] = '';
    $sum['north']['out']['shut']['s'] = '';
    $sum['north']['out']['shut']['m'] = '';
    $sum['north']['out']['shut']['l'] = '';
    $sum['south']['in']['open']['s'] = '';
    $sum['south']['in']['open']['m'] = '';
    $sum['south']['in']['open']['l'] = '';
    $sum['south']['in']['shut']['s'] = '';
    $sum['south']['in']['shut']['m'] = '';
    $sum['south']['in']['shut']['l'] = '';
    $sum['south']['out']['open']['s'] = '';
    $sum['south']['out']['open']['m'] = '';
    $sum['south']['out']['open']['l'] = '';
    $sum['south']['out']['shut']['s'] = '';
    $sum['south']['out']['shut']['m'] = '';
    $sum['south']['out']['shut']['l'] = '';
    $sum['east']['in']['open']['s'] = '';
    $sum['east']['in']['open']['m'] = '';
    $sum['east']['in']['open']['l'] = '';
    $sum['east']['in']['shut']['s'] = '';
    $sum['east']['in']['shut']['m'] = '';
    $sum['east']['in']['shut']['l'] = '';
    $sum['east']['out']['open']['s'] = '';
    $sum['east']['out']['open']['m'] = '';
    $sum['east']['out']['open']['l'] = '';
    $sum['east']['out']['shut']['s'] = '';
    $sum['east']['out']['shut']['m'] = '';
    $sum['east']['out']['shut']['l'] = '';
    $sum['west']['in']['open']['s'] = '';
    $sum['west']['in']['open']['m'] = '';
    $sum['west']['in']['open']['l'] = '';
    $sum['west']['in']['shut']['s'] = '';
    $sum['west']['in']['shut']['m'] = '';
    $sum['west']['in']['shut']['l'] = '';
    $sum['west']['out']['open']['s'] = '';
    $sum['west']['out']['open']['m'] = '';
    $sum['west']['out']['open']['l'] = '';
    $sum['west']['out']['shut']['s'] = '';
    $sum['west']['out']['shut']['m'] = '';
    $sum['west']['out']['shut']['l'] = '';
    $sum['upper']['in']['open']['s'] = '';
    $sum['upper']['in']['open']['m'] = '';
    $sum['upper']['in']['open']['l'] = '';
    $sum['upper']['in']['shut']['s'] = '';
    $sum['upper']['in']['shut']['m'] = '';
    $sum['upper']['in']['shut']['l'] = '';
    $sum['upper']['out']['open']['s'] = '';
    $sum['upper']['out']['open']['m'] = '';
    $sum['upper']['out']['open']['l'] = '';
    $sum['upper']['out']['shut']['s'] = '';
    $sum['upper']['out']['shut']['m'] = '';
    $sum['upper']['out']['shut']['l'] = '';
    $sum['lower']['in']['open']['s'] = '';
    $sum['lower']['in']['open']['m'] = '';
    $sum['lower']['in']['open']['l'] = '';
    $sum['lower']['in']['shut']['s'] = '';
    $sum['lower']['in']['shut']['m'] = '';
    $sum['lower']['in']['shut']['l'] = '';
    $sum['lower']['out']['open']['s'] = '';
    $sum['lower']['out']['open']['m'] = '';
    $sum['lower']['out']['open']['l'] = '';
    $sum['lower']['out']['shut']['s'] = '';
    $sum['lower']['out']['shut']['m'] = '';
    $sum['lower']['out']['shut']['l'] = '';
    foreach ($rows as $row) {
        if ($row->text('state') === 'open') {
            switch ($row->text('size')) {
                case 's':
                    $sum['north']['in']['open']['s'] .= $row->text('t0') . '|';
                    $sum['north']['out']['open']['s'] .= $row->text('t1') . '|';
                    $sum['south']['in']['open']['s'] .= $row->text('t2') . '|';
                    if ($full) {
                        $sum['south']['out']['open']['s'] .= $row->text('t3') . '|';
                    } else {
                        $sum['south']['out']['open']['s'] .= '|';
                    }
                    $sum['east']['in']['open']['s'] .= $row->text('t4') . '|';
                    $sum['east']['out']['open']['s'] .= $row->text('t5') . '|';
                    $sum['west']['in']['open']['s'] .= $row->text('t6') . '|';
                    $sum['west']['out']['open']['s'] .= $row->text('t7') . '|';
                    $sum['upper']['in']['open']['s'] .= $row->text('t8') . '|';
                    $sum['upper']['out']['open']['s'] .= $row->text('t9') . '|';
                    $sum['lower']['in']['open']['s'] .= $row->text('t10') . '|';
                    $sum['lower']['out']['open']['s'] .= $row->text('t11') . '|';
                    break;
                case 'm':
                    $sum['north']['in']['open']['m'] .= $row->text('t0') . '|';
                    $sum['north']['out']['open']['m'] .= $row->text('t1') . '|';
                    $sum['south']['in']['open']['m'] .= $row->text('t2') . '|';
                    if ($full) {
                        $sum['south']['out']['open']['m'] .= $row->text('t3') . '|';
                    } else {
                        $sum['south']['out']['open']['m'] .= '|';
                    }
                    $sum['east']['in']['open']['m'] .= $row->text('t4') . '|';
                    $sum['east']['out']['open']['m'] .= $row->text('t5') . '|';
                    $sum['west']['in']['open']['m'] .= $row->text('t6') . '|';
                    $sum['west']['out']['open']['m'] .= $row->text('t7') . '|';
                    $sum['upper']['in']['open']['m'] .= $row->text('t8') . '|';
                    $sum['upper']['out']['open']['m'] .= $row->text('t9') . '|';
                    $sum['lower']['in']['open']['m'] .= $row->text('t10') . '|';
                    $sum['lower']['out']['open']['m'] .= $row->text('t11') . '|';
                    break;
                default:
                    $sum['north']['in']['open']['l'] .= $row->text('t0') . '|';
                    $sum['north']['out']['open']['l'] .= $row->text('t1') . '|';
                    $sum['south']['in']['open']['l'] .= $row->text('t2') . '|';
                    if ($full) {
                        $sum['south']['out']['open']['l'] .= $row->text('t3') . '|';
                    } else {
                        $sum['south']['out']['open']['l'] .= '|';
                    }
                    $sum['east']['in']['open']['l'] .= $row->text('t4') . '|';
                    $sum['east']['out']['open']['l'] .= $row->text('t5') . '|';
                    $sum['west']['in']['open']['l'] .= $row->text('t6') . '|';
                    $sum['west']['out']['open']['l'] .= $row->text('t7') . '|';
                    $sum['upper']['in']['open']['l'] .= $row->text('t8') . '|';
                    $sum['upper']['out']['open']['l'] .= $row->text('t9') . '|';
                    $sum['lower']['in']['open']['l'] .= $row->text('t10') . '|';
                    $sum['lower']['out']['open']['l'] .= $row->text('t11') . '|';
                    break;
            }
        } else {
            switch ($row->text('size')) {
                case 's':
                    $sum['north']['in']['shut']['s'] .= $row->text('t0') . '|';
                    $sum['north']['out']['shut']['s'] .= $row->text('t1') . '|';
                    $sum['south']['in']['shut']['s'] .= $row->text('t2') . '|';
                    if ($full) {
                        $sum['south']['out']['shut']['s'] .= $row->text('t3') . '|';
                    } else {
                        $sum['south']['out']['shut']['s'] .= '|';
                    }
                    $sum['east']['in']['shut']['s'] .= $row->text('t4') . '|';
                    $sum['east']['out']['shut']['s'] .= $row->text('t5') . '|';
                    $sum['west']['in']['shut']['s'] .= $row->text('t6') . '|';
                    $sum['west']['out']['shut']['s'] .= $row->text('t7') . '|';
                    $sum['upper']['in']['shut']['s'] .= $row->text('t8') . '|';
                    $sum['upper']['out']['shut']['s'] .= $row->text('t9') . '|';
                    $sum['lower']['in']['shut']['s'] .= $row->text('t10') . '|';
                    $sum['lower']['out']['shut']['s'] .= $row->text('t11') . '|';
                    break;
                case 'm':
                    $sum['north']['in']['shut']['m'] .= $row->text('t0') . '|';
                    $sum['north']['out']['shut']['m'] .= $row->text('t1') . '|';
                    $sum['south']['in']['shut']['m'] .= $row->text('t2') . '|';
                    if ($full) {
                        $sum['south']['out']['shut']['m'] .= $row->text('t3') . '|';
                    } else {
                        $sum['south']['out']['shut']['m'] .= '|';
                    }
                    $sum['east']['in']['shut']['m'] .= $row->text('t4') . '|';
                    $sum['east']['out']['shut']['m'] .= $row->text('t5') . '|';
                    $sum['west']['in']['shut']['m'] .= $row->text('t6') . '|';
                    $sum['west']['out']['shut']['m'] .= $row->text('t7') . '|';
                    $sum['upper']['in']['shut']['m'] .= $row->text('t8') . '|';
                    $sum['upper']['out']['shut']['m'] .= $row->text('t9') . '|';
                    $sum['lower']['in']['shut']['m'] .= $row->text('t10') . '|';
                    $sum['lower']['out']['shut']['m'] .= $row->text('t11') . '|';
                    break;
                default:
                    $sum['north']['in']['shut']['l'] .= $row->text('t0') . '|';
                    $sum['north']['out']['shut']['l'] .= $row->text('t1') . '|';
                    $sum['south']['in']['shut']['l'] .= $row->text('t2') . '|';
                    if ($full) {
                        $sum['south']['out']['shut']['l'] .= $row->text('t3') . '|';
                    } else {
                        $sum['south']['out']['shut']['l'] .= '|';
                    }
                    $sum['east']['in']['shut']['l'] .= $row->text('t4') . '|';
                    $sum['east']['out']['shut']['l'] .= $row->text('t5') . '|';
                    $sum['west']['in']['shut']['l'] .= $row->text('t6') . '|';
                    $sum['west']['out']['shut']['l'] .= $row->text('t7') . '|';
                    $sum['upper']['in']['shut']['l'] .= $row->text('t8') . '|';
                    $sum['upper']['out']['shut']['l'] .= $row->text('t9') . '|';
                    $sum['lower']['in']['shut']['l'] .= $row->text('t10') . '|';
                    $sum['lower']['out']['shut']['l'] .= $row->text('t11') . '|';
                    break;
            }
        }
    }
    return $sum['north']['in']['open']['s'];
}
