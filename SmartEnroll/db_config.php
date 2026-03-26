<?php

function app_db_connect(): mysqli
{
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

    $conn = new mysqli(
        'sql102.infinityfree.com',
        'if0_41485200',
        'CHANGE_ME_WITH_YOUR_INFINITYFREE_DB_PASSWORD',
        'if0_41485200_smartenroll'
    );
    $conn->set_charset('utf8mb4');

    return $conn;
}
