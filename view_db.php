<?php
$db = new SQLite3('db');
echo "<h2>Rows in 'formdata' table:</h2><pre>";
$results = $db->query('SELECT * FROM formdata');
while ($row = $results->fetchArray(SQLITE3_ASSOC)) {
    print_r($row);
    echo "\n";
}
echo "</pre>";
?>
