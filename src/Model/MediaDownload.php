<?php

declare(strict_types=1);

namespace Looot\Model;

/** The bytes of a run's media file, from downloadMedia(). */
final class MediaDownload
{
    public function __construct(
        public readonly string $body,
        public readonly ?string $contentType,
    ) {
    }

    /** Writes the file to $path and returns the number of bytes written. */
    public function saveTo(string $path): int
    {
        $n = file_put_contents($path, $this->body);
        if ($n === false) {
            throw new \RuntimeException("Could not write {$path}");
        }
        return $n;
    }
}
