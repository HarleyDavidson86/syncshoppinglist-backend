<?php
declare(strict_types=1);

/**
 * Shopping items stored as a JSON list in a single file.
 * Every access holds a file lock (shared for reads, exclusive for writes),
 * so concurrent requests can neither see half-written data nor lose updates.
 */
final class ItemStore
{
    public function __construct(private readonly string $file)
    {
    }

    /** @return list<array> */
    public function all(): array
    {
        return $this->transaction(false, fn(array &$items) => $items);
    }

    public function find(int $id): ?array
    {
        return $this->transaction(false, function (array &$items) use ($id) {
            $i = self::indexOf($items, $id);
            return $i === null ? null : $items[$i];
        });
    }

    public function create(string $name): array
    {
        return $this->transaction(true, function (array &$items) use ($name) {
            $item = [
                'id' => max([0, ...array_map('intval', array_column($items, 'id'))]) + 1,
                'name' => $name,
                'createDatetime' => date('Y-m-d H:i:s'),
            ];
            $items[] = $item;
            return $item;
        });
    }

    public function update(int $id, string $name): ?array
    {
        return $this->transaction(true, function (array &$items) use ($id, $name) {
            $i = self::indexOf($items, $id);
            if ($i === null) {
                return null;
            }
            $items[$i]['name'] = $name;
            return $items[$i];
        });
    }

    public function delete(int $id): bool
    {
        return $this->transaction(true, function (array &$items) use ($id) {
            $i = self::indexOf($items, $id);
            if ($i === null) {
                return false;
            }
            array_splice($items, $i, 1);
            return true;
        });
    }

    private static function indexOf(array $items, int $id): ?int
    {
        foreach ($items as $i => $item) {
            if ((int) $item['id'] === $id) {
                return $i;
            }
        }
        return null;
    }

    /**
     * Runs $fn on the locked item list; writes the list back if $write is true.
     * A corrupt file throws instead of being treated as empty, so it is never overwritten.
     */
    private function transaction(bool $write, callable $fn): mixed
    {
        $fh = fopen($this->file, 'c+');
        if ($fh === false) {
            throw new RuntimeException("Cannot open {$this->file}");
        }
        try {
            if (!flock($fh, $write ? LOCK_EX : LOCK_SH)) {
                throw new RuntimeException("Cannot lock {$this->file}");
            }
            $json = stream_get_contents($fh);
            $items = trim((string) $json) === '' ? [] : json_decode($json, true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($items) || !array_is_list($items)) {
                throw new RuntimeException("{$this->file} does not contain a JSON list");
            }

            $result = $fn($items);

            if ($write) {
                $json = json_encode($items, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                if (!ftruncate($fh, 0) || !rewind($fh) || fwrite($fh, $json) !== strlen($json) || !fflush($fh)) {
                    throw new RuntimeException("Cannot write {$this->file}");
                }
            }
            return $result;
        } finally {
            flock($fh, LOCK_UN);
            fclose($fh);
        }
    }
}
