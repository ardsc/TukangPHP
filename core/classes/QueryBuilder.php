<?php

// ----------------------------------------------------------------------------
// Query builder
//
// Sing dijamin seragam ing kabeh driver (sqlite/mysql/pgsql/firebird):
//   - quoting identifier   -> backtick (mysql) vs kutip ganda (liyane)
//   - LIMIT / OFFSET       -> offset tanpa limit ditambal per driver, firebird
//                             nganggo ROWS (delengen compileLimit())
//   - boolean              -> ditulis manut tipe asli driver, diwaca dadi bool
//   - auto increment       -> insertGetId() mesthi mbalekake id, kalebu postgres
//                             lan firebird (RETURNING)
//
// Sing DUDU seragam: DB::transaction() ora didhukung ing firebird — delengen
// DB::transaction() kanggo alesane.
// ----------------------------------------------------------------------------

class QueryBuilder
{
    private $table;

    private $con;

    private $driver;

    private $columns = ["*"];

    private $wheres = [];

    private $bindings = [];

    private $orders = [];

    private $joins = [];

    private $groups = [];

    private $limit = null;

    private $offset = null;

    private $casts = [];

    private $key = "id";

    private $counter = 0;

    public function __construct($table, $con = "default")
    {
        $this->table = $table;
        $this->con = $con;
        $this->driver = DB::driver($con);
    }

    // -- konfigurasi ---------------------------------------------------------

    public function primaryKey($column)
    {
        $this->key = $column;

        return $this;
    }

    public function casts(array $casts)
    {
        $this->casts = array_merge($this->casts, $casts);

        return $this;
    }

    public function select($columns = ["*"])
    {
        $this->columns = is_array($columns) ? $columns : func_get_args();

        return $this;
    }

    // -- where ---------------------------------------------------------------

    private function pushWhere($sql, $boolean = "AND")
    {
        $this->wheres[] = ["sql" => $sql, "boolean" => $boolean];

        return $this;
    }

    private function operator($operator)
    {
        $operator = strtoupper(trim($operator));

        $allowed = ["=", "!=", "<>", "<", "<=", ">", ">=", "LIKE", "NOT LIKE"];

        if (!in_array($operator, $allowed)) {
            throw new DatabaseException("Operator '{$operator}' tidak diizinkan");
        }

        return $operator;
    }

    // Panandha "argumen ora diisi". Ora bisa mung ngecek null, merga
    // where('kolom', '=', null) kuwi panggilan sing sah lan beda tegese
    // karo where('kolom', null).
    const KOSONG = "\0__argumen_ora_diisi__";

    public function where($column, $operator = null, $value = self::KOSONG, $boolean = "AND")
    {
        // where('id', 5) padha karo where('id', '=', 5)
        if (self::KOSONG === $value) {
            $value = $operator;
            $operator = "=";
        }

        $operator = $this->operator($operator);

        $placeholder = $this->addBinding($column, $value);

        return $this->pushWhere(
            DB::quote($column, $this->con) . " {$operator} :{$placeholder}",
            $boolean
        );
    }

    public function orWhere($column, $operator = null, $value = self::KOSONG)
    {
        return $this->where($column, $operator, $value, "OR");
    }

    public function whereBetween($column, $min, $max, $boolean = "AND")
    {
        $bawah = $this->addBinding($column, $min);
        $dhuwur = $this->addBinding($column, $max);

        return $this->pushWhere(
            DB::quote($column, $this->con) . " BETWEEN :{$bawah} AND :{$dhuwur}",
            $boolean
        );
    }

    public function whereIn($column, array $values, $boolean = "AND")
    {
        if (empty($values)) {
            // dhaptar kosong tegese ora ono sing cocok — ora kabeh cocok
            return $this->pushWhere("1 = 0", $boolean);
        }

        $placeholders = [];

        foreach ($values as $value) {
            $placeholders[] = ":" . $this->addBinding($column, $value);
        }

        return $this->pushWhere(
            DB::quote($column, $this->con) . " IN (" . implode(", ", $placeholders) . ")",
            $boolean
        );
    }

    public function whereNotIn($column, array $values, $boolean = "AND")
    {
        if (empty($values)) return $this->pushWhere("1 = 1", $boolean);

        $placeholders = [];

        foreach ($values as $value) {
            $placeholders[] = ":" . $this->addBinding($column, $value);
        }

        return $this->pushWhere(
            DB::quote($column, $this->con) . " NOT IN (" . implode(", ", $placeholders) . ")",
            $boolean
        );
    }

    public function whereNull($column, $boolean = "AND")
    {
        return $this->pushWhere(DB::quote($column, $this->con) . " IS NULL", $boolean);
    }

    public function whereNotNull($column, $boolean = "AND")
    {
        return $this->pushWhere(DB::quote($column, $this->con) . " IS NOT NULL", $boolean);
    }

    // pintu darurat: SQL mentah, ora dijamin seragam antar driver
    public function whereRaw($sql, $bind = [], $boolean = "AND")
    {
        // prefix diwenehi nomer urut, ben whereRaw kaping pindho sing nganggo
        // jeneng binding sing padha ora numpuk sing dhisik
        list($compiled, $params) = DB::compileBindings($sql, $bind, "r" . $this->counter++);

        foreach ($params as $name => $value) {
            $this->bindings[$name] = $value;
        }

        return $this->pushWhere("({$compiled})", $boolean);
    }

    // -- join ------------------------------------------------------------------
    //
    // Rong sisi kondisi kuwi IDENTIFIER, dudu nilai — mula dikutip, dudu dibind.
    // Kanggo mbandhingake karo nilai, tetep nganggo where().

    public function join($table, $first, $operator, $second, $type = "INNER")
    {
        $type = strtoupper(trim($type));

        if (!in_array($type, ["INNER", "LEFT", "RIGHT"])) {
            throw new DatabaseException("Jenis join '{$type}' tidak diizinkan");
        }

        // sqlite ora ndhukung RIGHT JOIN sadurunge versi 3.39
        if ("RIGHT" === $type and "sqlite" === $this->driver) {
            throw new DatabaseException("RIGHT JOIN ora didhukung ing sqlite; waliken tabele banjur nganggo LEFT JOIN");
        }

        $this->joins[] = "{$type} JOIN " . DB::quote($table, $this->con)
            . " ON " . DB::quote($first, $this->con)
            . " " . $this->operator($operator)
            . " " . DB::quote($second, $this->con);

        return $this;
    }

    public function leftJoin($table, $first, $operator, $second)
    {
        return $this->join($table, $first, $operator, $second, "LEFT");
    }

    // -- urutan lan potongan -------------------------------------------------

    public function orderBy($column, $direction = "asc")
    {
        $direction = strtoupper($direction);

        if (!in_array($direction, ["ASC", "DESC"])) {
            throw new DatabaseException("Arah urutan '{$direction}' tidak valid");
        }

        $this->orders[] = DB::quote($column, $this->con) . " {$direction}";

        return $this;
    }

    public function groupBy($columns)
    {
        $daftar = is_array($columns) ? $columns : func_get_args();

        foreach ($daftar as $column) {
            $this->groups[] = DB::quote($column, $this->con);
        }

        return $this;
    }

    public function limit($limit)
    {
        $this->limit = (int) $limit;

        return $this;
    }

    public function offset($offset)
    {
        $this->offset = (int) $offset;

        return $this;
    }

    // -- kompilasi -----------------------------------------------------------

    private function addBinding($column, $value)
    {
        $safe = preg_replace('/[^A-Za-z0-9_]/', "_", $column);

        $name = "w_{$safe}_" . $this->counter++;

        $this->bindings[$name] = $value;

        return $name;
    }

    // Saben syarat nggawa konektore dhewe. Sing kapisan konektore diabaikan,
    // dadi where()->orWhere() ora ngasilake "WHERE OR ...".
    private function compileWhere()
    {
        if (empty($this->wheres)) return "";

        $bagean = "";

        foreach ($this->wheres as $urutan => $where) {
            $bagean .= 0 === $urutan ? "" : " {$where["boolean"]} ";
            $bagean .= $where["sql"];
        }

        return " WHERE " . $bagean;
    }

    private function compileJoin()
    {
        if (empty($this->joins)) return "";

        return " " . implode(" ", $this->joins);
    }

    private function compileGroup()
    {
        if (empty($this->groups)) return "";

        return " GROUP BY " . implode(", ", $this->groups);
    }

    private function compileOrder()
    {
        if (empty($this->orders)) return "";

        return " ORDER BY " . implode(", ", $this->orders);
    }

    private function compileLimit()
    {
        if (null === $this->limit and null === $this->offset) return "";

        // Firebird ora nduwe LIMIT/OFFSET — nganggo ROWS <awal> TO <akhir>,
        // 1-indexed lan nempel ing mburi query persis kaya driver liyane.
        // FIRST/SKIP (alternatif liyane Firebird) ora dienggo merga kudu
        // nempel ing ngarep SELECT, dadi bakal meksa toSql() dirombak.
        if ("firebird" == $this->driver) {
            if (null !== $this->limit and null === $this->offset) {
                return " ROWS {$this->limit}";
            }

            $awal = (null === $this->offset ? 0 : $this->offset) + 1;

            if (null !== $this->limit) {
                $akhir = $awal + $this->limit - 1;

                return " ROWS {$awal} TO {$akhir}";
            }

            // OFFSET tanpa LIMIT: padha karo driver liyane, nganggo wates
            // dhuwur sing ora mungkin kegayuh
            return " ROWS {$awal} TO " . PHP_INT_MAX;
        }

        if (null !== $this->limit and null === $this->offset) {
            return " LIMIT {$this->limit}";
        }

        if (null !== $this->limit) {
            return " LIMIT {$this->limit} OFFSET {$this->offset}";
        }

        // OFFSET tanpa LIMIT: postgres oleh, mysql lan sqlite ora oleh.
        // Loro driver kuwi butuh LIMIT palsu sing gedhene ora mungkin kegayuh.
        if ("mysql" == $this->driver) {
            return " LIMIT 18446744073709551615 OFFSET {$this->offset}";
        }

        if ("sqlite" == $this->driver) {
            return " LIMIT -1 OFFSET {$this->offset}";
        }

        return " OFFSET {$this->offset}";
    }

    private function compileColumns()
    {
        $columns = [];

        foreach ($this->columns as $column) {
            $columns[] = DB::quote($column, $this->con);
        }

        return implode(", ", $columns);
    }

    public function toSql()
    {
        return "SELECT " . $this->compileColumns()
            . " FROM " . DB::quote($this->table, $this->con)
            . $this->compileJoin()
            . $this->compileWhere()
            . $this->compileGroup()
            . $this->compileOrder()
            . $this->compileLimit();
    }

    private function run($sql)
    {
        $pdo = DB::connection($this->con);

        try {
            $statement = $pdo->prepare($sql);

            foreach ($this->bindings as $name => $value) {
                DB::bindParam($statement, $name, $value, $this->driver);
            }

            $statement->execute();
        } catch (PDOException $e) {
            throw new DatabaseException(
                "Query gagal ({$this->driver}): " . $e->getMessage(),
                $sql,
                $this->bindings,
                $e
            );
        }

        return $statement;
    }

    private function hydrate($statement)
    {
        $booleans = DB::booleanColumns($statement, $this->driver);

        $rows = [];

        while ($row = $statement->fetch(PDO::FETCH_ASSOC)) {
            $row = DB::normalizeRow($row, $booleans);

            foreach ($this->casts as $column => $type) {
                if (array_key_exists($column, $row)) {
                    $row[$column] = DB::castValue($row[$column], $type);
                }
            }

            $rows[] = $row;
        }

        $statement->closeCursor();

        return $rows;
    }

    // -- eksekusi ------------------------------------------------------------

    public function get()
    {
        return $this->hydrate($this->run($this->toSql()));
    }

    public function first()
    {
        $rows = $this->limit(1)->get();

        return empty($rows) ? null : $rows[0];
    }

    // -- agregat ---------------------------------------------------------------
    //
    // Agregat mesthi ngabaikan ORDER BY, LIMIT, lan OFFSET — sing diitung
    // kabeh baris sing cocok, dudu sepotong sing lagi ditampilake.

    public function aggregate($fungsi, $column = "*")
    {
        $fungsi = strtoupper(trim($fungsi));

        if (!in_array($fungsi, ["COUNT", "SUM", "AVG", "MIN", "MAX"])) {
            throw new DatabaseException("Agregat '{$fungsi}' tidak diizinkan");
        }

        $target = "*" === $column ? "*" : DB::quote($column, $this->con);

        // firebird ngetung AVG() kolom INTEGER nganggo aritmetika integer
        // (50/4 dadi 12, dudu 12.5) — telu driver liyane otomatis promosi
        // dadi desimal. Dicast dhisik ben kelakuane padha.
        if ("AVG" === $fungsi and "firebird" === $this->driver and "*" !== $target) {
            $target = "CAST({$target} AS DOUBLE PRECISION)";
        }

        $sql = "SELECT {$fungsi}({$target}) AS hasil FROM " . DB::quote($this->table, $this->con)
            . $this->compileJoin()
            . $this->compileWhere()
            . $this->compileGroup();

        $statement = $this->run($sql);

        $row = $statement->fetch(PDO::FETCH_ASSOC);

        $statement->closeCursor();

        // reset(), dudu $row["hasil"] — firebird nglipet alias sing ora
        // dikutip dadi UPPERCASE ("HASIL"), dadi jenenge ora mesthi "hasil"
        // apa anane. reset() njukuk nilai kolom siji-sijine iki tanpa
        // gumantung marang jeneng key-e.
        return false === $row ? null : reset($row);
    }

    public function count()
    {
        return (int) $this->aggregate("COUNT", "*");
    }

    // SUM ing tabel kosong mbalekake NULL ing telu driver — diseragamake dadi 0
    // supaya sing manggil ora perlu ngecek null saben arep ngitung.
    public function sum($column)
    {
        $hasil = $this->aggregate("SUM", $column);

        return null === $hasil ? 0.0 : (float) $hasil;
    }

    public function avg($column)
    {
        $hasil = $this->aggregate("AVG", $column);

        return null === $hasil ? null : (float) $hasil;
    }

    // min/max ora dicast — isine bisa tanggal utawa teks, dudu mung angka
    public function min($column)
    {
        return $this->aggregate("MIN", $column);
    }

    public function max($column)
    {
        return $this->aggregate("MAX", $column);
    }

    public function exists()
    {
        return $this->count() > 0;
    }

    // -- paginasi --------------------------------------------------------------
    //
    // Ngitung total lan njukuk sak kaca ing sepisan panggilan. Cacah total
    // diitung seko salinan builder tanpa limit/offset, dadi filter sing wis
    // dipasang tetep melu nanging potongan kacane ora.
    public function paginate($perPage = 15, $page = null)
    {
        $perPage = max(1, (int) $perPage);

        if (null === $page) {
            $page = (int) Request::query("page");
        }

        $page = max(1, (int) $page);

        $penghitung = clone $this;

        $total = $penghitung->count();

        $lastPage = 0 === $total ? 1 : (int) ceil($total / $perPage);

        $data = $this->limit($perPage)->offset(($page - 1) * $perPage)->get();

        return [
            "data" => $data,
            "total" => $total,
            "per_page" => $perPage,
            "page" => $page,
            "last_page" => $lastPage,
            "from" => empty($data) ? null : ($page - 1) * $perPage + 1,
            "to" => empty($data) ? null : ($page - 1) * $perPage + count($data),
        ];
    }

    public function insert(array $values)
    {
        $columns = [];
        $placeholders = [];

        foreach ($values as $column => $value) {
            $columns[] = DB::quote($column, $this->con);
            $placeholders[] = ":" . $this->addBinding($column, $value);
        }

        $sql = "INSERT INTO " . DB::quote($this->table, $this->con)
            . " (" . implode(", ", $columns) . ")"
            . " VALUES (" . implode(", ", $placeholders) . ")";

        $statement = $this->run($sql);

        return $statement->rowCount();
    }

    // auto increment diseragamake: mesthi mbalekake id sing lagi digawe,
    // kalebu ing postgres sing sejatine butuh RETURNING
    public function insertGetId(array $values)
    {
        // Nek nilai primary key-e pancen melu dikirim, kuwi wis jawaban sing
        // paling bener — ora perlu takon maneh menyang database. Iki uga sing
        // nggawe primary key wujud teks (UUID, kode) tetep bener: lastInsertId()
        // ing mysql mbalekake "0" lan ing sqlite mbalekake rowid, loro-lorone
        // ora ono gandhengane karo kolom sing dimaksud.
        $eksplisit = array_key_exists($this->key, $values) ? $values[$this->key] : null;

        $columns = [];
        $placeholders = [];

        foreach ($values as $column => $value) {
            $columns[] = DB::quote($column, $this->con);
            $placeholders[] = ":" . $this->addBinding($column, $value);
        }

        $sql = "INSERT INTO " . DB::quote($this->table, $this->con)
            . " (" . implode(", ", $columns) . ")"
            . " VALUES (" . implode(", ", $placeholders) . ")";

        // postgres lan firebird pareng RETURNING — firebird malah kudu, merga
        // lastInsertId()-e ora didhukung pdo_firebird babar pisan
        if (in_array($this->driver, ["pgsql", "firebird"], true)) {
            $sql .= " RETURNING " . DB::quote($this->key, $this->con);

            $statement = $this->run($sql);

            $row = $statement->fetch(PDO::FETCH_ASSOC);

            $statement->closeCursor();

            return false === $row ? null : self::normalizeId(reset($row));
        }

        $this->run($sql);

        if (null !== $eksplisit) return self::normalizeId($eksplisit);

        $id = DB::connection($this->con)->lastInsertId();

        // mysql mbalekake "0" nalika tabele ora nduwe kolom AUTO_INCREMENT —
        // kuwi tegese "ora ono", dudu id nol
        if ("0" === (string) $id) return null;

        return self::normalizeId($id);
    }

    // Auto increment biasane angka, nanging primary key uga bisa UUID utawa
    // kode teks. Meksa (int) bakal ngowahi "a3f9-..." dadi 0 — mula sing
    // dicast mung sing pancen wujud angka.
    private static function normalizeId($id)
    {
        if (null === $id or false === $id or "" === $id) return null;

        // ctype_digit ben "0123" utawa id sing luwih gedhe tinimbang PHP_INT_MAX
        // ora rusak nalika dicast
        if (is_string($id) and ctype_digit($id) and (string) (int) $id === $id) {
            return (int) $id;
        }

        if (is_int($id)) return $id;

        return $id;
    }

    public function update(array $values)
    {
        if (empty($values)) return 0;

        $sets = [];

        // binding SET kudu didaftar dhisik ben urutane bener ing driver
        // sing sensitif urutan; jenenge unik dadi aman dicampur karo where
        foreach ($values as $column => $value) {
            $sets[] = DB::quote($column, $this->con)
                . " = :" . $this->addBinding("set_{$column}", $value);
        }

        $sql = "UPDATE " . DB::quote($this->table, $this->con)
            . " SET " . implode(", ", $sets)
            . $this->compileWhere();

        return $this->run($sql)->rowCount();
    }

    public function delete()
    {
        $sql = "DELETE FROM " . DB::quote($this->table, $this->con)
            . $this->compileWhere();

        return $this->run($sql)->rowCount();
    }
}
