<?php

declare(strict_types=1);

namespace Looot\Model;

/**
 * Base for every response model: typed properties for the documented fields, and the full
 * decoded JSON kept in toArray() and array access, so fields the gateway adds later stay reachable.
 *
 * @implements \ArrayAccess<string, mixed>
 */
abstract class Model implements \ArrayAccess, \JsonSerializable
{
    /** @param array<string, mixed> $data Decoded JSON object. */
    public function __construct(protected readonly array $data)
    {
    }

    /** Builds the model from a decoded JSON value; anything but an object becomes an empty model. */
    public static function from(mixed $data): static
    {
        return new static(is_array($data) ? $data : []);
    }

    /** The full decoded JSON, unknown keys included. */
    public function toArray(): array
    {
        return $this->data;
    }

    /** One raw field, or $default when it is absent. */
    public function get(string $key, mixed $default = null): mixed
    {
        return array_key_exists($key, $this->data) ? $this->data[$key] : $default;
    }

    public function jsonSerialize(): mixed
    {
        return $this->data === [] ? new \stdClass() : $this->data;
    }

    public function offsetExists(mixed $offset): bool
    {
        return isset($this->data[$offset]);
    }

    public function offsetGet(mixed $offset): mixed
    {
        return $this->data[$offset] ?? null;
    }

    public function offsetSet(mixed $offset, mixed $value): void
    {
        throw new \LogicException('looot response models are read-only.');
    }

    public function offsetUnset(mixed $offset): void
    {
        throw new \LogicException('looot response models are read-only.');
    }

    protected function str(string $key): ?string
    {
        $v = $this->data[$key] ?? null;
        return is_string($v) ? $v : (is_int($v) || is_float($v) ? (string) $v : null);
    }

    protected function float(string $key): ?float
    {
        $v = $this->data[$key] ?? null;
        return is_int($v) || is_float($v) ? (float) $v : null;
    }

    protected function int(string $key): ?int
    {
        $v = $this->data[$key] ?? null;
        return is_int($v) ? $v : (is_float($v) ? (int) $v : null);
    }

    protected function bool(string $key): ?bool
    {
        $v = $this->data[$key] ?? null;
        return is_bool($v) ? $v : null;
    }

    /** @return array<mixed>|null */
    protected function arr(string $key): ?array
    {
        $v = $this->data[$key] ?? null;
        return is_array($v) ? $v : null;
    }

    /**
     * Maps a JSON list to models.
     *
     * @template T of Model
     * @param class-string<T> $class
     * @return list<T>
     */
    protected function listOf(string $key, string $class): array
    {
        $out = [];
        foreach ($this->arr($key) ?? [] as $row) {
            $out[] = $class::from($row);
        }
        return $out;
    }

    /**
     * @template T of Model
     * @param class-string<T> $class
     * @return T|null
     */
    protected function one(string $key, string $class): ?Model
    {
        $v = $this->arr($key);
        return $v === null ? null : $class::from($v);
    }
}
