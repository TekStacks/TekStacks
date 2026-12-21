<?php

namespace App\Http\Controllers\Api;

use App\Api\Batch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * @group Batch
 *
 * Many adds and edits in one call.
 */
class BatchController extends ApiController
{
    /**
     * Run a batch of writes
     *
     * Up to 200 operations, each an add or an edit this API already has: a `method` (POST or PATCH), a `path` under
     * /v1 (such as `/subnets/sub_aB3xK9pQRn/addresses`) and the `body` that route takes. They run in the order given, in
     * one transaction, each with this token's permissions and the same checks, limits and audit entry as when sent
     * alone. A later operation can name the record an earlier one added or changed with `$ref:N` (N its position from
     * 0), in its path or as a whole value in its body: add a location, then rooms with `"location": "$ref:0"`. Either all
     * are kept or none: when any fails, every operation is still tried so the answer lists every failure, keyed by its
     * position (`operations.3.address`), and nothing is kept (422). A batch counts once against the rate limit. Send an
     * `Idempotency-Key` header to make a retry safe.
     *
     * @bodyParam operations object[] required The writes, in order: 1 to 200.
     * @bodyParam operations[].method string required POST or PATCH. Example: POST
     * @bodyParam operations[].path string required A v1 write path. Example: /locations
     * @bodyParam operations[].body object The body that route takes. No-example
     *
     * @response 200 {"data": [{"status": 201, "body": {"data": {"id": "loc_aB3xK9pQRn", "object": "location", "name": "Westside Branch"}}}]}
     * @response 422 {"message": "1 of 2 operations failed; nothing was saved.", "errors": {"operations.1.name": ["The name field is required."]}, "failed": [1], "data": [{"status": 201, "body": null}, {"status": 422, "body": {"message": "The name field is required."}}]}
     */
    public function __invoke(Request $request, Batch $batch): JsonResponse
    {
        $body = $this->body($request, ['operations']);
        Validator::make($body, [
            'operations' => ['required', 'list', 'min:1', 'max:'.Batch::MAX],
            'operations.*' => ['array:method,path,body'],
            'operations.*.method' => ['required', 'string', 'in:POST,PATCH,post,patch'],
            'operations.*.path' => ['required', 'string', 'max:500'],
            'operations.*.body' => ['sometimes', 'array'],
        ], ['operations.*.method.in' => 'POST or PATCH: a batch adds and edits.'])->validate();

        $operations = [];
        $errors = [];
        foreach ($body['operations'] as $i => $operation) {
            $method = strtoupper($operation['method']);
            if ($batch->route($method, (string) preg_replace('/\$ref:\d+/', 'ref_0000000000', $operation['path'])) === null) {
                $errors["operations.{$i}.path"] = ['Not an add or edit this API has. Name a v1 write path, such as /locations.'];
            }
            if (isset($operation['body']) && $operation['body'] !== [] && array_is_list($operation['body'])) {
                $errors["operations.{$i}.body"] = ['The body is a JSON object.'];
            }
            $operations[] = ['method' => $method, 'path' => $operation['path'], 'body' => $operation['body'] ?? []];
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        [$ok, $answers] = $batch->run($this->token($request), $operations);
        if ($ok) {
            return response()->json(['data' => $answers]);
        }

        $failed = [];
        $errors = [];
        foreach ($answers as $i => $answer) {
            if ($answer['status'] < 300) {
                // Rolled back with the rest: what it would have been is not kept.
                $answers[$i]['body'] = null;

                continue;
            }
            $failed[] = $i;
            $fields = $answer['body']['errors'] ?? null;
            if (is_array($fields) && $fields !== []) {
                foreach ($fields as $field => $messages) {
                    $errors["operations.{$i}.{$field}"] = (array) $messages;
                }
            } else {
                $errors["operations.{$i}"] = [(string) ($answer['body']['message'] ?? 'That could not be done.')];
            }
        }

        return response()->json([
            'message' => count($failed).' of '.count($answers).' operations failed; nothing was saved.',
            'errors' => $errors,
            'failed' => $failed,
            'data' => $answers,
        ], 422);
    }
}
