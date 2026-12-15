<?php
// Reads tables, columns, primary keys, foreign keys and unique keys out of a SQLite file.
// Used by build.cjs on a throw-away database made by the migrations. Usage: php dump_schema.php in.sqlite out.json
$db = new PDO('sqlite:' . $argv[1]);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$out = [];
$tables = $db->query("select name from sqlite_master where type='table' and name not like 'sqlite_%' order by name")->fetchAll(PDO::FETCH_COLUMN);
foreach ($tables as $t) {
    $cols = [];
    foreach ($db->query("pragma table_info(\"$t\")") as $c) {
        $cols[] = ['name' => $c['name'], 'type' => strtolower($c['type']), 'notnull' => (int)$c['notnull'], 'pk' => (int)$c['pk'], 'default' => $c['dflt_value']];
    }
    $fks = [];
    foreach ($db->query("pragma foreign_key_list(\"$t\")") as $f) {
        $fks[] = ['col' => $f['from'], 'ref' => $f['table'], 'refcol' => $f['to'], 'delete' => $f['on_delete']];
    }
    $uniq = [];
    foreach ($db->query("pragma index_list(\"$t\")") as $i) {
        if ($i['unique']) {
            $cs = [];
            foreach ($db->query("pragma index_info(\"{$i['name']}\")") as $ii) { $cs[] = $ii['name']; }
            $uniq[] = $cs;
        }
    }
    $out[$t] = ['columns' => $cols, 'fks' => $fks, 'unique' => $uniq];
}
file_put_contents($argv[2], json_encode($out, JSON_PRETTY_PRINT));
echo count($tables), " tables\n";
