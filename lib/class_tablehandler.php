<?php

class Table
{
    // Column names are backtick-quoted since MySQL 8 reserved a number of new
    // keywords (e.g. "empty", used by the tours table) that were plain identifiers
    // under the old MySQL 5.x this schema was written for. A handful of table defs
    // use the array key for a raw constraint clause instead of a column name (e.g.
    // 'PRIMARY KEY' => '(f_conf_id,f_team_id)') - those aren't identifiers and must
    // be left unquoted, so only plain single-word keys get backticked.
    private static function colDef($key, $val) {
        $ident = preg_match('/^\w+$/', $key) ? "`$key`" : $key;
        return "$ident\t $val";
    }

    public static function createTable($name, $tblStruct) {
        $query = 'CREATE TABLE '.$name.' (
            '.implode(', ', array_map(array('Table', 'colDef'), array_keys($tblStruct), array_values($tblStruct))).'
        )';
        return mysql_query("DROP TABLE IF EXISTS $name") && mysql_query($query);
    }

    public static function createTableIfNotExists($name, $tblStruct) {
        $query = 'CREATE TABLE IF NOT EXISTS '.$name.' (
            '.implode(', ', array_map(array('Table', 'colDef'), array_keys($tblStruct), array_values($tblStruct))).'
        )';
        return mysql_query($query);
    }
}