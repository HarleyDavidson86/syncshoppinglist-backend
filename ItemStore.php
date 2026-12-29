<?php
declare(strict_types=1);

/**
 * Shopping items stored as a JSON list in a single file.
 * Every access holds a file lock (shared for reads, exclusive for writes),
 * so concurrent requests can neither see half-written data nor lose updates.
 */
final class ItemStore
{
    /** Checked items are removed this long after they were checked. */
    private const CHECKED_LIFETIME_SECONDS = 24 * 60 * 60;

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
                'checkedDatetime' => null,
            ];
            $items[] = $item;
            return $item;
        });
    }

    /** Changes only the given fields; null leaves a field as it is. */
    public function update(int $id, ?string $name, ?bool $checked): ?array
    {
        return $this->transaction(true, function (array &$items) use ($id, $name, $checked) {
            $i = self::indexOf($items, $id);
            if ($i === null) {
                return null;
            }
            if ($name !== null) {
                $items[$i]['name'] = $name;
            }
            if ($checked === false && $items[$i]['checkedDatetime'] !== null) {
                // A reopened item counts as the newest one: the app shows the end of the list on top.
                $item = array_replace($items[$i], ['checkedDatetime' => null]);
                array_splice($items, $i, 1);
                $items[] = $item;
                return $item;
            }
            if ($checked === true) {
                // Checking again keeps the first time, so a repeated request does not extend the lifetime.
                $items[$i]['checkedDatetime'] ??= date('Y-m-d H:i:s');
            }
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
     * Drops expired checked items and adds the checkedDatetime missing in items stored by older versions.
     *
     * @param list<array> $items
     * @return list<array>
     */
    private static function withoutExpired(array $items): array
    {
        $cutoff = time() - self::CHECKED_LIFETIME_SECONDS;
        $current = [];
        foreach ($items as $item) {
            $item += ['checkedDatetime' => null];
            $checkedAt = $item['checkedDatetime'] === null ? false : strtotime($item['checkedDatetime']);
            if ($checkedAt === false || $checkedAt > $cutoff) {
                $current[] = $item;
            }
        }
        return $current;
    }

    /**
     * Runs $fn on the locked item list; writes the list back if $write is true.
     * Expired items are hidden from $fn; the next write also removes them from the file.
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

            $items = self::withoutExpired($items);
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
