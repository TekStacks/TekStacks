<?php

namespace App\Http\Requests\Install;

use App\Install\ConnectDatabase;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The installer's database step form: a failure redirects back to the step with each field's message and what was typed in the session. The password is never flashed, by the
 * exception handler's dontFlash list. The rules are ConnectDatabase's own, so the form and the class refuse the same
 * input; the token gate (EnsureInstallUnlocked) is the only authorization.
 */
class StoreInstallDatabaseRequest extends FormRequest
{
    /** The step is shown on the installer's one page, never on a referer the browser may not send. */
    protected $redirect = '/install';

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return ConnectDatabase::rules();
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ConnectDatabase::messages();
    }
}
