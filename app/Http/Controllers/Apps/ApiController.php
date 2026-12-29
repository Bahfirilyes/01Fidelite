<?php

namespace App\Http\Controllers\Apps;

use App\Apps\Apps;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** API « Mes applications », appelée par les autres applis 01Consulting (jeton APPS_TOKEN). */
class ApiController extends Controller
{
    public function provision(Request $request, Apps $apps)
    {
        $data = $request->validate([
            'from' => ['required', Rule::in(array_keys(config('apps.catalog'))), Rule::notIn([Apps::self()])],
            'account_id' => ['required', 'integer'],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190'],
            'password_hash' => ['required', 'string', 'max:255'],
            'business' => ['required', 'string', 'max:120'],
            'whatsapp' => ['nullable', 'string', 'max:20'],
            'locale' => ['nullable', 'in:fr,ar,en'],
            'extra' => ['nullable', 'array'],
        ]);
        $data['email'] = mb_strtolower($data['email']);
        $result = $apps->provisioned($data);

        return $result ? response()->json($result, 201) : response()->json(['error' => 'exists'], 409);
    }

    public function sso(Request $request, Apps $apps)
    {
        $data = $request->validate([
            'from' => ['required', 'string'],
            'from_account_id' => ['required', 'integer'],
            'account_id' => ['required', 'integer'],
        ]);
        $url = $apps->sso($data['from'], (int) $data['from_account_id'], (int) $data['account_id']);

        return $url ? ['url' => $url] : response()->json(['error' => 'not_linked'], 403);
    }
}
