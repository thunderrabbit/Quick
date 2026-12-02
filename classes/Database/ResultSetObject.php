<?php

namespace Database;

/**
 * @implements \Iterator<int, array<string, mixed>|false|null>
 */
abstract class ResultSetObject implements \Iterator
{
    /** @var int|null Number of rows */
    protected $numRows;

    /** @var array<string, mixed>|false|null The current row */
    protected $data;

    /** @var int Current row number */
    protected $currentRowNum = -1;

    /** @var list<array<string, mixed>>|null */
    protected $array_of_data;

    /**
     * @return array<string, mixed>|false|null
     */
    public function __get(string $var)
    {
        //variable $this->data is read only
        if ($var == "data") {
            return $this->data;
        } else {
            return null;
        }
    }

    public function current(): mixed
    {
        return $this->data;
    }

    /* This method is called after Iterator::rewind and Iterator::next to check if the current position is valid. */
    public function valid(): bool
    {
        return $this->data != false;
    }

    /* Returns the key of the current element. */
    public function key(): mixed
    {
        return $this->currentRowNum;
    }

    /* Moves the current position to the next element.  */
    public function next(): void
    {
        $this->setRow($this->currentRowNum + 1);
    }

    /* Rewinds back to the first element of the Iterator.  */
    public function rewind(): void
    {
        $this->setRow(0);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function toArray()
    {
        if (!is_array($this->array_of_data)) {
            $this->array_of_data = array();
            if ($this->numRows()) {
                $tmpRowNum = ($this->currentRowNum >= 0) ? $this->currentRowNum : 0;
                $this->rewind();

                while ($this->valid()) {
                    $this->array_of_data[] = $this->data;
                    $this->next();
                }

                $this->setRow($tmpRowNum);
            }
        }
        return $this->array_of_data;
    }

    /**
     * returns the number of rows in this ResultSet
     *
     * @return int|string|null
     */
    abstract public function numRows();

    /**
     * @param int $rowNum
     */
    abstract public function setRow($rowNum): void;

    abstract public function close(): void;
}
