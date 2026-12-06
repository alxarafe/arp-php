<?php

declare(strict_types=1);

use Alxarafe\Arp\Dictionary\Internal\{Parser,Projection};

require_once __DIR__ . '/crud-composition.php';

function crudResult(array $result): void
{
    output(match ($result['status']) {
        'success' => 200, 'conflict' => 409, 'failed' => 500, default => 422
    }, $result);
}

function crudRoute(string $path, string $method, bool $allowedOrigin): void
{
    header('Cache-Control: no-store');
    $token = getenv('ARP_DEMO_CRUD_TOKEN') ?: '';
    if (strlen($token) < 32 || !hash_equals('Bearer ' . $token, $_SERVER['HTTP_AUTHORIZATION'] ?? '')) {
        problem(403, 'DEMO_UNAUTHORIZED');
        return;
    }
    if (!in_array($path, ['/demo/crud/targets','/demo/crud/metadata','/demo/crud/invoke'], true)) {
        problem(404, 'DEMO_HTTP_ERROR');
        return;
    }
    if ($method !== ($path === '/demo/crud/invoke' ? 'POST' : 'GET')) {
        problem(405, 'DEMO_HTTP_ERROR');
        return;
    }
    if ($method === 'POST' && (!$allowedOrigin || ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') === 'cross-site')) {
        problem(403, 'DEMO_ORIGIN_REQUIRED');
        return;
    }
    $context = ['identity' => 'demo-local', 'policyRevision' => 'demo-http-1'];
    if ($method === 'GET') {
        $query = $_SERVER['QUERY_STRING'] ?? '';
        if ($path === '/demo/crud/targets') {
            if ($query !== '') {
                problem(400, 'DEMO_INPUT_SHAPE');
                return;
            }
            [, , $profile] = crudComposition();
            output(200, $profile->targets($context) + ['demoProtocol' => 'arp-demo-php-crud/2']);
            return;
        }
        if (preg_match('/\Atarget=([^&;]+)\z/D', $query, $match) !== 1) {
            problem(400, 'DEMO_INPUT_SHAPE');
            return;
        }
        [, , $profile] = crudComposition();
        $metadata = $profile->metadata(urldecode($match[1]), $context);
        if ($metadata === null) {
            problem(404, 'DEMO_TARGET_UNAVAILABLE');
            return;
        }
        $metadata['demoProtocol'] = 'arp-demo-php-crud/2';
        $metadata['pagination']['maxPage'] = 100;
        $metadata['delete'] = ['confirmation' => 'complete displayed values', 'privateEvidence' => false];
        $metadata['update'] = ['baseline' => 'changed fields', 'onConflict' => 'reload'];
        output(200, $metadata);
        return;
    }
    if (($_SERVER['QUERY_STRING'] ?? '') !== '') {
        problem(400, 'DEMO_INPUT_SHAPE');
        return;
    }
    if (strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '', 2)[0])) !== 'application/json') {
        problem(415, 'DEMO_JSON_REQUIRED');
        return;
    }
    $body = file_get_contents('php://input', false, null, 0, 65537);
    if ($body === false || strlen($body) > 65536) {
        problem(413, 'DEMO_REQUEST_REJECTED');
        return;
    }
    try {
        $request = Parser::parse($body, 'json');
        if (
            !$request instanceof stdClass || !isset($request->target, $request->operation, $request->inputs)
            || array_diff(array_keys((array)$request), ['target','operation','inputs'])
            || !is_string($request->target) || !is_string($request->operation)
            || !$request->inputs instanceof stdClass
        ) {
            throw new InvalidArgumentException();
        }
    } catch (Throwable) {
        problem(400, 'DEMO_INPUT_SHAPE');
        return;
    }
    [, $host, $profile] = crudComposition();
    $metadata = $profile->metadata($request->target, $context);
    if ($metadata === null) {
        problem(404, 'DEMO_TARGET_UNAVAILABLE');
        return;
    }
    if (!in_array($request->operation, $metadata['operations'], true)) {
        crudResult(['status' => 'rejected', 'diagnostics' => [
            ['code' => 'UNAVAILABLE', 'family' => 'operation-not-allowed']]]);
        return;
    }
    $inputs = $request->inputs;
    if ($request->operation === 'DELETE') {
        if (
            array_diff(array_keys((array)$inputs), ['key','confirmedValues'])
            || !($inputs->key ?? null) instanceof stdClass
            || !($inputs->confirmedValues ?? null) instanceof stdClass
        ) {
            problem(400, 'DEMO_DELETE_CONFIRMATION_REQUIRED');
            return;
        }
        $read = $host->readForDelete($request->target, $inputs->key, $context);
        if ($read['status'] !== 'success') {
            crudResult($read);
            return;
        }
        $actual = $read['output']['record']['values'] ?? null;
        $expected = (array)$inputs->confirmedValues;
        $actual = $actual === null ? null : (array)$actual;
        ksort($expected);
        if ($actual !== null) {
            ksort($actual);
        }
        // Exact parsed scalar kinds and all visible fields must match; no normalization of consent.
        if ($actual === null || Projection::encode((object)$actual) !== Projection::encode((object)$expected)) {
            output(409, ['status' => 'conflict', 'diagnostics' => [
                ['code' => 'DEMO_DELETE_CONCURRENT_CHANGE', 'family' => 'invalid-data']]]);
            return;
        }
        $request->inputs = (object)['key' => $inputs->key,
            'precondition' => (object)$read['output']['precondition']];
    } elseif ($request->operation === 'UPDATE' && property_exists($inputs, 'confirmation')) {
        problem(400, 'DEMO_UPDATE_RELOAD_REQUIRED');
        return;
    } elseif ($request->operation === 'LIST') {
        // Core cursors belong to one ListGetHost. Replay bounded pages in this request instead of exporting them.
        $page = $inputs->page ?? 1;
        if (
            !is_int($page) || $page < 1 || $page > 100
            || array_diff(array_keys((array)$inputs), ['limit','page'])
        ) {
            problem(400, 'DEMO_INPUT_SHAPE');
            return;
        }
        unset($inputs->page);
        for ($number = 1; $number <= $page; ++$number) {
            $result = $host->invoke(Projection::encode($request), $context);
            if ($result['status'] !== 'success') {
                crudResult($result);
                return;
            }
            $next = $result['output']['page']['next'];
            if ($number === $page || $next === null) {
                if ($number < $page) {
                    $result['output']['records'] = [];
                }
                $result['output']['page']['next'] = $next === null ? null : $page + 1;
                crudResult($result);
                return;
            }
            $inputs->continuation = $next;
        }
    }
    crudResult($host->invoke(Projection::encode($request), $context));
}
