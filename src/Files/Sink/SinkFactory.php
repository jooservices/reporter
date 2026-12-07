<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Files\Sink;

use JOOservices\Reporter\Exception\ConfigurationException;
use JOOservices\Reporter\Files\LocalFileStore;
use JOOservices\Reporter\Target\FileTarget;
use JOOservices\Reporter\Target\MemoryTarget;
use JOOservices\Reporter\Target\StoreTarget;
use JOOservices\Reporter\Target\StreamTarget;
use JOOservices\Reporter\Target\Target;

/**
 * Turns a destination into the sink that writes it. A new kind of destination is added here and
 * nowhere else; no exporter learns about paths or stores.
 */
final readonly class SinkFactory
{
    public function for(Target $target): ArtifactSink
    {
        if ($target instanceof FileTarget) {
            return new StoreSink(new LocalFileStore(), $target->path);
        }

        if ($target instanceof StoreTarget) {
            return new StoreSink($target->store, $target->key);
        }

        if ($target instanceof StreamTarget) {
            return new StreamSink($target);
        }

        if ($target instanceof MemoryTarget) {
            return new MemorySink($target);
        }

        throw new ConfigurationException('This kind of destination has no sink.', [
            'target' => $target->describe(),
            'type' => $target::class,
        ]);
    }
}
