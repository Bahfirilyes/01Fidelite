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

    /** Changement du profil du commerçant dans une appli liée (Sync). */
    public function sync(Request $request)
    {
        $data = $request->validate([
            'from' => ['required', Rule::in(array_keys(config('apps.catalog'))), Rule::notIn([Apps::self()])],
            'from_account_id' => ['required', 'integer'],
            'account_id' => ['required', 'integer'],
            'changes' => ['required', 'array'],
            'changes.user' => ['nullable', 'array'],
            'changes.user.name' => ['sometimes', 'required', 'string', 'max:120'],
            'changes.user.email' => ['sometimes', 'required', 'email', 'max:190'],
            'changes.user.locale' => ['sometimes', 'nullable', 'in:fr,ar,en'],
            'changes.password_hash' => ['nullable', 'string', 'max:255'],
            'changes.business' => ['nullable', 'array'],
            'changes.business.name' => ['sometimes', 'required', 'string', 'max:120'],
            'changes.business.*' => ['nullable', 'string', 'max:255'],
            'changes.logo_url' => ['nullable', 'string', 'max:500'],
        ]);
        if (isset($data['changes']['user']['email'])) {
            $data['changes']['user']['email'] = mb_strtolower($data['changes']['user']['email']);
        }
        $r = \App\Apps\Sync::receive($data);

        return response()->json($r, $r['status']);
    }

    /** Réglages propres à cette appli, pour la page « Paramètres » unique d'une appli reliée. */
    public function settings(Request $request, \App\Apps\Settings $settings)
    {
        $r = $settings->describe($this->settingsIds($request));

        return $r ? response()->json($r) : response()->json(['error' => 'not_linked'], 403);
    }

    public function saveSettings(Request $request, \App\Apps\Settings $settings)
    {
        $data = $this->settingsIds($request) + $request->validate([
            'section' => ['required', 'string', 'max:40'],
            'values' => ['nullable', 'array'],
        ]);
        $r = $settings->apply($data);

        return $r ? response()->json($r) : response()->json(['error' => 'not_linked'], 403);
    }

    private function settingsIds(Request $request): array
    {
        return $request->validate([
            'from' => ['required', Rule::in(array_keys(config('apps.catalog'))), Rule::notIn([Apps::self()])],
            'from_account_id' => ['required', 'integer'],
            'account_id' => ['required', 'integer'],
            'locale' => ['nullable', 'in:fr,ar,en'],
        ]);
    }
}
