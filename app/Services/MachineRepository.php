<?php

declare(strict_types=1);

final class MachineRepository
{
    private string $stateFile;

    public function __construct(string $stateFile)
    {
        $this->stateFile = $stateFile;
        $directory = dirname($stateFile);

        if (!is_dir($directory)) {
            mkdir($directory, 0777, true);
        }
    }

    public function read(): array
    {
        return $this->withLock(static function (array $state): array {
            return [
                'state' => $state,
                'payload' => $state,
                'status' => 200,
                'persist' => false,
            ];
        });
    }

    public function mutate(callable $callback): array
    {
        return $this->withLock($callback);
    }

    private function withLock(callable $callback): array
    {
        $handle = fopen($this->stateFile, 'c+');

        if ($handle === false) {
            throw new RuntimeException('No se puede abrir el almacenamiento del simulador.');
        }

        try {
            if (!flock($handle, LOCK_EX)) {
                throw new RuntimeException('No se puede bloquear el almacenamiento del simulador.');
            }

            rewind($handle);
            $contents = stream_get_contents($handle);
            $decoded = is_string($contents) && trim($contents) !== '' ? json_decode($contents, true) : null;
            $state = is_array($decoded) ? MachineService::normalizeState($decoded) : MachineService::defaultState();

            $result = $callback($state);

            if (!is_array($result) || !array_key_exists('state', $result) || !array_key_exists('payload', $result)) {
                throw new RuntimeException('La mutacion del estado no ha devuelto un formato valido.');
            }

            if (($result['persist'] ?? true) === true) {
                $encoded = json_encode($result['state'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

                if ($encoded === false) {
                    throw new RuntimeException('No se puede serializar el estado del simulador.');
                }

                ftruncate($handle, 0);
                rewind($handle);
                fwrite($handle, $encoded);
                fflush($handle);
            }

            flock($handle, LOCK_UN);

            return [
                'payload' => $result['payload'],
                'status' => $result['status'] ?? 200,
            ];
        } finally {
            fclose($handle);
        }
    }
}
