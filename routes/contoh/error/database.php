<?php

/**
* @method GET
*/
return function () {

    // Query menyang tabel sing ora ono. Sing dijajal ing kene: mode production
    // ora oleh mbocorake SQL, jeneng tabel, utawa path berkas menyang klien —
    // nanging kabeh kuwi kudu tetep mlebu ing storage/logs/error-*.log
    return DB::fetchAll("SELECT * FROM tabel_rahasia_sing_ora_ono WHERE id = {id}", ["id" => 1]);
};
