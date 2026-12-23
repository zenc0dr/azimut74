<?php namespace Zen\Worker\Api;

class Collect
{
    public function ping()
    {
        $expected = (string) env('COLLECTOR_SYNC_TOKEN', '');
        $given = (string) ($_SERVER['HTTP_X_AZIMUT_SYNC_TOKEN'] ?? '');
        if ($expected === '' || $given === '' || !hash_equals($expected, $given)) {
            abort(404);
        }

        $php = PHP_BINARY ?: 'php';
        $artisan = base_path('artisan');
        $cmd = escapeshellarg($php) . ' ' . escapeshellarg($artisan) . ' worker:collector-sync > /dev/null 2>&1 &';
        exec($cmd);
        return response('', 204);
    }
}
