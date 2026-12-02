<?php

namespace Database;

interface DbInterface
{
    // This DbInterface is more of a proof of concept than anything useful, per se
    // I just want a bit of a check on class type as I move toward dependency injection

    /**
     * @param string $tablename
     * @param string $paramtypes
     * @param array<string, mixed> $record column name => value
     * @return int|string|null
     */
    public function insertFromRecord($tablename, $paramtypes, $record);

    /**
     * @param string $sql
     * @param string|null $paramtypes one letter per bound value, as mysqli_stmt::bind_param() takes
     * @param mixed $var1 the first bound value, or an array of them; more may follow
     * @return ResultSetObject
     */
    public function fetchResults($sql, $paramtypes = null, $var1 = null);

    /**
     * @param string $sql
     * @param string|null $paramtypes one letter per bound value, as mysqli_stmt::bind_param() takes
     * @param mixed $var1 the first bound value, or an array of them; more may follow
     * @return int|string|null
     */
    public function executeSQL($sql, $paramtypes = null, $var1 = null);
}
