<?php

namespace App\Services\EmailTemplate;

use App\Models\Company;
use App\Models\Customer;

class VariableInterpolator
{
    /**
     * @param  bool  $html  Escapes each value, so a name cannot add its own markup to an email
     */
    public function interpolate(string $content, ?Company $company = null, ?Customer $customer = null, bool $html = false): string
    {
        $map = [];

        /* ---------- company ---------- */
        if ($company) {
            $map = array_merge(
                $map,
                $company->specialVariableValues(),
                $company->variables()->pluck('value', 'key')->toArray(),
            );
        }

        /* ---------- customer ---------- */
        if ($customer) {

            // built-ins
            foreach ($customer->specialVariableValues() as $k => $v) {
                $map["CUSTOMER.$k"] = $v;
            }

            // custom fields
            $values = $customer->loadMissing('customVariableValues.variable')->customVariableValues
                ->pluck('value', 'variable.key')      // COUNT_OF_GOATS => "13"
                ->toArray();

            foreach ($values as $key => $value) {
                $map["CUSTOMER.$key"] = $value;
            }
        }

        return preg_replace_callback(
            '/\{\{\s*([A-Z0-9._]+)\s*}}/',
            static fn ($m) => isset($map[$m[1]]) ? ($html ? e((string) $map[$m[1]]) : (string) $map[$m[1]]) : $m[0],
            $content
        );
    }
}
