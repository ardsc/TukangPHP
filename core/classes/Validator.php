<?php

// ============================================================================
// Validator
//
//   $hasil = Validator::make($data, ['nama' => 'required|string|max:100']);
//   // ['data' => [...], 'errors' => [...]]
//
// Sing biasa dienggo ing route dudu iki, nanging Request::validate() sing
// otomatis mbalesi 422 nalika gagal.
//
// Aturan anyar bisa didaftar kanthi rong cara:
//
//   1. Validator::extend('telepon', function ($rules, $data, $field) { ... });
//   2. fungsi global bernama {aturan}Check — adhedhasar konvensi, ora perlu didaftar
//
// Saben aturan mbalekake array error: [nama_field => pesen]. Array kosong
// tegese lolos.
// ============================================================================

class Validator
{
    private static $custom = [];

    public static function extend($rule, $callback)
    {
        self::$custom[$rule] = $callback;
    }

    public static function forget($rule)
    {
        unset(self::$custom[$rule]);
    }

    // Golek sing nggarap aturan iki. Urutane: sing didaftar liwat extend(),
    // banjur aturan bawaan, banjur fungsi global {aturan}Check.
    private static function resolve($rule)
    {
        if (isset(self::$custom[$rule])) return self::$custom[$rule];

        $method = "rule" . ucfirst($rule);

        if (method_exists(__CLASS__, $method)) return [__CLASS__, $method];

        $function = "{$rule}Check";

        if (function_exists($function)) return $function;

        return null;
    }

    public static function make($data, $rules)
    {
        $errors = [];

        foreach ($rules as $field => $rule_str) {
            $daftar = explode("|", $rule_str);

            if (
                !isset($data[$field]) or
                // tetap validasi ketika data di set tapi keadaan tidak kosong atau "0"
                (empty($data[$field]) and $data[$field] !== "0")
            ) {
                if (in_array("required", $daftar)) {
                    $errors[$field] = "Tidak boleh kosong";
                }

                $data[$field] = null;

                continue;
            }

            $sadurunge = count($errors);

            $jeneng = [];

            foreach ($daftar as $satu) {
                $bagean = explode(":", $satu);

                $jeneng[] = $bagean[0];

                $param = [$rules, $data, $field];

                if (isset($bagean[1])) {
                    $param = array_merge($param, explode(",", $bagean[1]));
                }

                $handler = self::resolve($bagean[0]);

                if (null !== $handler) {
                    // `+` nahan kunci sing wis ono — dadi error sing pisanan
                    // sing menang. Nganggo array_merge, aturan burine bakal
                    // nimpa: 'umur' => 'int|max:100' kanthi nilai "sewelas"
                    // bakal mbalesi "Tidak boleh lebih dari 100" tinimbang
                    // "Harus berformat angka".
                    $errors = $errors + call_user_func_array($handler, $param);
                } elseif ($bagean[0]) {
                    throw new RuntimeException("Validasi untuk {$bagean[0]} tidak ditemukan");
                }
            }

            // Cast dilakoni ing kene, DUDU ing njero aturan. Fungsi aturan nampa
            // $data kanthi nilai, dadi owah-owahan ing njerone mesthi kebuwang —
            // mula ngowahi tipe kudu dilakoni ing sisi sing nyekel datane.
            //
            // Mung di-cast nalika field-e lolos; nek gagal, nilai asline
            // ditinggal apa anane supaya pesen error tetep nuduhake sing dikirim.
            if (count($errors) === $sadurunge) {
                $data[$field] = self::cast($data[$field], $jeneng);
            }
        }

        return [
            "data" => $data,
            "errors" => $errors,
        ];
    }


    // ------------------------------------------------------------------------
    // Cast
    //
    // Aturan sing nyebutake tipe uga nemtokake tipe asil validasi:
    //
    //   'umur'  => 'required|int'      ->  int
    //   'harga' => 'numeric'           ->  float
    //   'kode'  => 'string'            ->  string
    //
    // Nek ora ono siji-sijia aturan tipe, nilaine ditinggal apa anane (string,
    // kaya sing teka seko query string utawa form).
    // ------------------------------------------------------------------------

    private static function cast($value, array $jeneng)
    {
        $tipe = null;

        // aturan tipe sing pungkasan ditulis sing menang
        foreach ($jeneng as $satu) {
            if (in_array($satu, ["int", "numeric", "string"], true)) $tipe = $satu;
        }

        if (null === $tipe) return $value;

        if (is_array($value)) {
            foreach ($value as $key => $item) {
                $value[$key] = self::castOne($item, $tipe);
            }

            return $value;
        }

        return self::castOne($value, $tipe);
    }

    private static function castOne($value, $tipe)
    {
        if (null === $value) return null;

        // array utawa objek (umpamane data berkas unggahan) ora dicekel
        if (!is_scalar($value)) return $value;

        if ("string" === $tipe) return (string) $value;

        // 'int' dianggep angka bunder biasa — dicast apa anane. Sengaja ORA melu
        // mbuwang titik: "30.5" kudu dadi 30, dudu 305.
        if ("int" === $tipe) return (int) $value;

        // 'numeric' pancen kanggo format Indonesia (titik = pemisah ewon,
        // koma = desimal), padha karo sing wis dianggep min:n lan max:n
        return (float) str_replace([".", ","], ["", "."], (string) $value);
    }


    // ------------------------------------------------------------------------
    // Aturan bawaan
    // ------------------------------------------------------------------------

    public static function ruleRequired($_, $data, $field)
    {
        $errors = [];

        if (is_array($data[$field])) {
            foreach ($data[$field] as $key => $value) {
                if ($value == "") $errors["{$field}[$key]"] = "Tidak boleh kosong";
            }
        } else {
            if ($data[$field] == "") $errors[$field] = "Tidak boleh kosong";
        }

        return $errors;
    }

    public static function ruleInt($_, $data, $field)
    {
        $errors = [];

        if (is_array($data[$field])) {
            foreach ($data[$field] as $key => $value) {
                if (!is_numeric($value)) $errors["{$field}[$key]"] = "Harus berformat angka";
            }
        } else {
            if (!is_numeric($data[$field])) $errors[$field] = "Harus berformat angka";
        }

        return $errors;
    }

    public static function ruleString($_, $data, $field)
    {
        // ora ono sing bisa gagal ing kene — aturan iki mung penanda tipe,
        // dienggo min/max kanggo mutusake diukur dawane utawa nilaine
        return [];
    }

    public static function ruleNumeric($_, $data, $field)
    {
        $errors = [];

        if (is_array($data[$field])) {
            foreach ($data[$field] as $key => $value) {
                $value = str_replace([".", ","], [null, "."], $value);

                if (!is_numeric($value)) $errors["{$field}[$key]"] = "Harus berformat angka";
            }
        } else {
            $value = str_replace([".", ","], [null, "."], $data[$field]);

            if (!is_numeric($value)) $errors[$field] = "Harus berformat angka";
        }

        return $errors;
    }

    public static function ruleEmail($_, $data, $field)
    {
        $errors = [];

        if (is_array($data[$field])) {
            foreach ($data[$field] as $key => $value) {
                if (!filter_var($value, FILTER_VALIDATE_EMAIL)) {
                    $errors["{$field}[$key]"] = "Harus berformat email";
                }
            }
        } else {
            if (!filter_var($data[$field], FILTER_VALIDATE_EMAIL)) {
                $errors[$field] = "Harus berformat email";
            }
        }

        return $errors;
    }

    // Aturan sing mung mbandhingake karo pola. Regex-e dipisah dadi peta ben
    // ora ono patang fungsi sing isine padha kabeh.
    private static function matchPattern($data, $field, $regex, $pesen)
    {
        $errors = [];

        if (is_array($data[$field])) {
            foreach ($data[$field] as $key => $value) {
                if (!preg_match($regex, $value)) $errors["{$field}[$key]"] = $pesen;
            }
        } else {
            if (!preg_match($regex, $data[$field])) $errors[$field] = $pesen;
        }

        return $errors;
    }

    public static function ruleDate($_, $data, $field)
    {
        return self::matchPattern(
            $data,
            $field,
            '/^[0-9]{4}-(0[1-9]|1[0-2])-(0[1-9]|[1-2][0-9]|3[0-1])$/',
            "Harus berformat tanggal"
        );
    }

    public static function ruleTime($_, $data, $field)
    {
        return self::matchPattern(
            $data,
            $field,
            '/^([01]?[0-9]|2[0-3]):[0-5][0-9](:[0-5][0-9])?$/',
            "Harus berformat waktu"
        );
    }

    public static function ruleDaterange($_, $data, $field)
    {
        return self::matchPattern(
            $data,
            $field,
            '/^[0-9]{4}-(0[1-9]|1[0-2])-(0[1-9]|[1-2][0-9]|3[0-1]) to [0-9]{4}-(0[1-9]|1[0-2])-(0[1-9]|[1-2][0-9]|3[0-1])$/',
            "Harus berformat tanggal"
        );
    }

    public static function ruleMoney($_, $data, $field)
    {
        return self::matchPattern(
            $data,
            $field,
            '/^(?!0\.00)\d{1,3}(\.\d{3})*(,\d\d)?$/',
            "Harus berformat uang"
        );
    }

    public static function ruleLength($_, $data, $field, $length)
    {
        $errors = [];

        if (is_array($data[$field])) {
            foreach ($data[$field] as $key => $value) {
                if (strlen((string) $value) != $length) {
                    $errors["{$field}[$key]"] = "Harus berjumlah $length karakter";
                }
            }
        } else {
            if (strlen((string) $data[$field]) != $length) {
                $errors[$field] = "Harus berjumlah $length karakter";
            }
        }

        return $errors;
    }

    // Field sing melu aturan int/numeric diukur NILAINE; liyane diukur DAWANE.
    private static function angka($rules, $field)
    {
        if (!isset($rules[$field])) return false;

        $daftar = explode("|", $rules[$field]);

        return in_array("int", $daftar) || in_array("numeric", $daftar);
    }

    public static function ruleMax($rules, $data, $field, $max)
    {
        $errors = [];

        $angka = self::angka($rules, $field);

        $nilai = is_array($data[$field]) ? $data[$field] : [$field => $data[$field]];

        foreach ($nilai as $key => $value) {
            $kunci = is_array($data[$field]) ? "{$field}[$key]" : $field;

            if ($angka) {
                if (str_replace([".", ","], [null, "."], $value) > $max) {
                    $errors[$kunci] = "Tidak boleh lebih dari $max";
                }
            } else {
                if (strlen($value) > $max) $errors[$kunci] = "Maksimal $max karakter";
            }
        }

        return $errors;
    }

    public static function ruleMin($rules, $data, $field, $min)
    {
        $errors = [];

        $angka = self::angka($rules, $field);

        $nilai = is_array($data[$field]) ? $data[$field] : [$field => $data[$field]];

        foreach ($nilai as $key => $value) {
            $kunci = is_array($data[$field]) ? "{$field}[$key]" : $field;

            if ($angka) {
                if (str_replace([".", ","], [null, "."], $value) < $min) {
                    $errors[$kunci] = "Tidak boleh kurang dari $min";
                }
            } else {
                if (strlen($value) < $min) $errors[$kunci] = "Minimal $min karakter";
            }
        }

        return $errors;
    }

    // Sing dibandhingake MUNG dhaptar pilihane. Ati-ati nek arep ngowahi iki:
    // nganggo func_get_args() bakal nyeret $rules, $data, lan jeneng $field melu
    // mlebu pembanding — efeke nilai sing kebeneran padha karo jeneng field-e
    // bakal mesthi lolos.
    public static function ruleIn($_, $data, $field, ...$pilihan)
    {
        $errors = [];

        if (is_array($data[$field])) {
            foreach ($data[$field] as $key => $value) {
                if (!in_array($value, $pilihan)) $errors["{$field}[$key]"] = "Tidak valid";
            }
        } else {
            if (!in_array($data[$field], $pilihan)) $errors[$field] = "Tidak valid";
        }

        return $errors;
    }

    public static function ruleConfirmation($_, $data, $field, $field_to_confirm)
    {
        $errors = [];

        if (is_array($data[$field])) {
            foreach ($data[$field] as $key => $value) {
                $pembanding = isset($data[$field_to_confirm][$key])
                    ? $data[$field_to_confirm][$key]
                    : null;

                if ($value != $pembanding) $errors["{$field}[$key]"] = "Tidak valid";
            }
        } else {
            $pembanding = isset($data[$field_to_confirm]) ? $data[$field_to_confirm] : null;

            if ($data[$field] != $pembanding) $errors[$field] = "Tidak valid";
        }

        return $errors;
    }
}
