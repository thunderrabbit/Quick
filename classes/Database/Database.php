<?php

namespace Database;

class Database implements DbInterface
{
    /** MySQL error number for a duplicate key (ER_DUP_ENTRY). */
    private const ERROR_DUPLICATE_KEY = 1062;

    /** @var string */
    private $charEncoding = "UTF8";
    /** @var \mysqli|null */
    private $dbObj;
    /** @var string */
    private $host;
    /** @var string */
    private $username;
    /** @var string */
    private $passwd;
    /** @var string */
    private $dbname;
    /** @var string|false */
    private $tz_offset = false;

    /**
     * @param string $host
     * @param string $username
     * @param string $passwd
     * @param string $dbname
     * @param string $charEncoding
     */
    public function __construct($host, $username, $passwd, $dbname = '', $charEncoding = 'UTF8')
    {
        $this->host = $host;
        $this->username = $username;
        $this->passwd = $passwd;
        $this->dbname = $dbname;
        $this->charEncoding = $charEncoding;
    }

// end __construct

    public function connect(): bool
    {
//If we're already connected return true;
        // mysqli::ping() is deprecated since PHP 8.4. Quick's requests are
        // short-lived, so holding a connected mysqli is enough of a check.
        if (!$this->dbObj instanceof \mysqli || $this->dbObj->connect_errno) {
            $this->dbObj = new \mysqli($this->host, $this->username, $this->passwd, $this->dbname);

            if ($this->dbObj->connect_error) {
                sleep(1);
                $this->dbObj = new \mysqli($this->host, $this->username, $this->passwd, $this->dbname);
                if ($this->dbObj->connect_error) {
                    throw new \Database\EDatabaseException("Could not connect to server after trying with 1s sleep (" . $this->dbObj->errno . ") " . $this->dbObj->error);
                } else {
                    $this->setEncoding($this->charEncoding);
                }
            } else {
                $this->setEncoding($this->charEncoding);
            }
        }
        $this->setTimezone();
        return true;
    }

    public function setTimezone(): void
    {
        $now = new \DateTime();
        $mins = $now->getOffset() / 60;

        $sgn = ($mins < 0 ? -1 : 1);
        $mins = abs($mins);
        $hrs = floor($mins / 60);
        $mins -= $hrs * 60;
        $offset = sprintf('%+d:%02d', $hrs * $sgn, $mins);

        if ($this->tz_offset === false || $this->tz_offset != $offset) {
            $this->tz_offset = $offset;
            $this->executeSql("SET time_zone='$offset';");
        }
    }

    /**
     * @param string $charEncoding
     */
    public function setEncoding($charEncoding): void
    {
        $this->charEncoding = $charEncoding;
        $this->dbObj->set_charset($this->charEncoding);
    }

    /**
     * @param string $sql
     */
    public function prepare($sql): \mysqli_stmt
    {
        $this->connect(); //Connect if we aren't already

        if (!$stmt = $this->dbObj->prepare($sql)) {
            throw new \Database\EDatabaseException($this->dbObj->error);
        }
        return $stmt;
    }

    /**
     * Executes an UPDATE, INSERT or DELETE statement on the database.
     * Returns the insert_id or affected_rows, where relevant, or null.
     *
     * @param string $sql
     * @return int|string|null
     */
    private function executeSimpleSQL($sql)
    {
        $this->connect(); //Connect if we aren't already

        $this->dbObj->query($sql);

        $result = ($this->dbObj->insert_id > 0) ? $this->dbObj->insert_id : null;
        return $result;
    }

    /**
     * Executes an UPDATE, INSERT or DELETE statement on the database.
     * Returns the insert_id or affected_rows, where relevant, or null.
     *
     * @param string $sql
     * @param string $paramtypes
     * @param array<int, mixed> $parameters
     * @return int|string|null
     */
    private function executePreparedSQL($sql, $paramtypes, $parameters)
    {
        $bindParam = [];
        //Connect attempt is made in the prepare function.
        $stmt = $this->prepare($sql);

        $bindParam[] = $paramtypes;

        $param_arr = array_merge($bindParam, $parameters);
        if (!call_user_func_array(array($stmt, 'bind_param'), $this->refValues($param_arr))) {
            throw new \Database\EDatabaseException("Bind parameters failed");
        }

        $stmt->execute();
        if ($this->dbObj->errno != 0) {
            if ($this->dbObj->errno == self::ERROR_DUPLICATE_KEY) {
                throw new \Database\EDuplicateKey($this->dbObj->error);
            } else {
                throw new \Database\EDatabaseException($this->dbObj->error);
            }
        }
        $stmt->store_result();

        $result = ($stmt->insert_id > 0) ? $stmt->insert_id : null;
        $stmt->free_result();
        $stmt->close();
        unset($stmt);
        return $result;
    }

    /**
     * @param string $sql
     * @param string|null $paramtypes one letter per bound value, as mysqli_stmt::bind_param() takes
     * @param mixed $var1 the first bound value, or an array of them; more may follow
     * @return int|string|null
     */
    public function executeSQL($sql, $paramtypes = null, $var1 = null)
    {
        if (isset($paramtypes)) {
            $parameters = array();
            $paramcount = func_num_args();
            for ($i = 2; $i < $paramcount; $i++) {
                $tmpVar = func_get_arg($i);
                if (is_array($tmpVar)) {
                    foreach ($tmpVar as $var) {
                        $parameters[] = $var;
                    }
                } else {
                    $parameters[] = $tmpVar;
                }
            }

            return $this->executePreparedSQL($sql, $paramtypes, $parameters);
        } else {
            return $this->executeSimpleSQL($sql);
        }
    }

    /**
     * @param string $sql
     */
    private function fetchSimpleResults($sql): ResultSetObjectResult
    {
        $this->connect(); //Connect if we aren't already

        $result = $this->dbObj->query($sql);

        return new ResultSetObjectResult($result);
    }

    /**
     * @param string $sql
     * @param string $paramtypes
     * @param array<int, mixed> $params
     */
    private function fetchPreparedResults($sql, $paramtypes, $params): ResultSetObjectStmt
    {
        $bindParam = [];
        //Connect attempt is made in the prepare function.
        $stmt = $this->prepare($sql);

        if (!empty($paramtypes) && !empty($params)) {
            $bindParam[] = $paramtypes;
            $param_arr = array_merge($bindParam, $params);
            if (!call_user_func_array(array($stmt, 'bind_param'), $this->refValues($param_arr))) {
                throw new \Database\EDatabaseException("Bind parameters failed");
            }
        }

        $stmt->execute();
        if ($this->dbObj->errno != 0) {
            throw new \Database\EDatabaseException($this->dbObj->error);
        }
        $stmt->store_result();

        return new ResultSetObjectStmt($stmt);
    }

    /**
     * @param array<int, mixed> $arr
     * @return array<int, mixed>
     */
    private function refValues($arr)
    {
        if (strnatcmp(phpversion(), '5.3') >= 0) { //Reference is required for PHP 5.3+
            $refs = array();
            foreach ($arr as $key => $value) {
                $refs[$key] = &$arr[$key];
            }
            return $refs;
        }
        return $arr;
    }

    /**
     * @param string $sql
     * @param string|null $paramtypes one letter per bound value, as mysqli_stmt::bind_param() takes
     * @param mixed $var1 the first bound value, or an array of them; more may follow
     */
    public function fetchResults($sql, $paramtypes = null, $var1 = null): ResultSetObject
    {
        if (isset($paramtypes) && $paramtypes) {
            $params = array();
            $paramcount = func_num_args();
            for ($i = 2; $i < $paramcount; $i++) {
                $tmpVar = func_get_arg($i);
                if (is_array($tmpVar)) {
                    foreach ($tmpVar as $var) {
                        $params[] = $var;
                    }
                } else {
                    $params[] = $tmpVar;
                }
            }
            return $this->fetchPreparedResults($sql, $paramtypes, $params);
        } else {
            return $this->fetchSimpleResults($sql);
        }
    }

    /**
     * @param string $tablename
     * @param string $paramtypes
     * @param array<string, mixed> $record column name => value
     * @return int|string|null
     */
    public function insertFromRecord($tablename, $paramtypes, $record)
    {
        return $this->insertRecord($tablename, false, $paramtypes, $record);
    }

    /**
     * @param string $tablename
     * @param bool $ignore_duplicate_keys
     * @param string $paramtypes
     * @param array<string, mixed> $record column name => value
     * @return int|string|null
     */
    public function insertRecord($tablename, $ignore_duplicate_keys, $paramtypes, $record)
    {
        $vars = null;
        $values = null;

        if (strlen($paramtypes) != count($record)) {
            throw new \Database\EDatabaseException(__FUNCTION__ . ": Num elements in paramtype string != num of bind variables in record array. " . strlen($paramtypes) . " != " . count($record));
        }

        foreach ($record as $key => $val) {
            $vars .= "`" . $key . "`, ";
            $values .= " ? , ";
        }
        $vars = rtrim($vars, ", ");
        $values = rtrim($values, ", ");

        if ($ignore_duplicate_keys) {
            return $this->executeSQL("INSERT IGNORE INTO `" . trim($tablename, " `") . "` ({$vars}) VALUES ({$values}) ", $paramtypes, $record);
        } else {
            return $this->executeSQL("INSERT INTO `" . trim($tablename, " `") . "` ({$vars}) VALUES ({$values}) ", $paramtypes, $record);
        }
    }
}
