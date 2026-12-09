<?php
require_once __DIR__ . '/../inc/helpers.php';
require_once __DIR__ . '/../inc/phase-overview.php';
$circuits = [['id'=>1,'name'=>'Bühne <A>','amp_limit'=>16],['id'=>2,'name'=>'FOH','amp_limit'=>5]];
$items = [
 ['circuit_id'=>1,'phase'=>'L1','quantity'=>2,'power_w'=>120,'voltage_v'=>120,'name'=>'Lampe','brand'=>'Marke','connector'=>'TRUE1','remarks'=>'Links <script>'],
 ['circuit_id'=>1,'phase'=>'L2','quantity'=>1,'power_w'=>400,'voltage_v'=>400,'name'=>'Licht','brand'=>'','connector'=>'Schuko','remarks'=>''],
 ['circuit_id'=>2,'phase'=>'L3','quantity'=>2,'power_w'=>1000,'voltage_v'=>230,'name'=>'FOH','brand'=>'','connector'=>'','remarks'=>''],
];
ob_start(); render_phase_overview($circuits,$items); $html=ob_get_clean();
foreach (['2,00 A','1,00 A','8,70 A','Überlast','Anschluss unbekannt','Keine Geräte','Bühne &lt;A&gt;','Links &lt;script&gt;'] as $value) {
 if (!str_contains($html,$value)) throw new RuntimeException('Missing expected content: '.$value);
}
if (str_contains($html,'<script>') || str_contains($html,'<form') || str_contains($html,'draggable=')) throw new RuntimeException('Public overview must be escaped and read-only');
if (substr_count($html,'class="phase-visual phase-visual-')!==6) throw new RuntimeException('Each circuit needs three phases');
echo "PASS phase cards: per-device voltages, quantity totals, overloads, empty phases, connectors, escaping and read-only rendering\n";

ob_start(); render_print_device_list($circuits,$items); $list=ob_get_clean();
foreach (['Geräteliste','TRUE1','Bühne &lt;A&gt;','2,00 A','8,70 A','Links &lt;script&gt;'] as $value) {
 if (!str_contains($list,$value)) throw new RuntimeException('Missing print detail: '.$value);
}
echo "PASS printed device list: circuit, phase, connector, correct current and escaped remarks\n";
