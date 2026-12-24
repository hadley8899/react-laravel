<?php

namespace Database\Factories;

use App\Models\EmailTemplate;
use App\Models\EmailTemplateRevision;
use Illuminate\Database\Eloquent\Factories\Factory;

class EmailTemplateRevisionFactory extends Factory
{
    protected $model = EmailTemplateRevision::class;

    public function definition(): array
    {
        return [
            'template_id' => EmailTemplate::factory(),
            'layout_json' => fn (array $revision) => EmailTemplate::query()->find($revision['template_id'])->layout_json,
            'html_cached' => fn (array $revision) => EmailTemplate::query()->find($revision['template_id'])->html_cached,
            'text_cached' => fn (array $revision) => EmailTemplate::query()->find($revision['template_id'])->text_cached,
            'created_by' => fn (array $revision) => EmailTemplate::query()->find($revision['template_id'])->created_by,
            'created_at' => now(),
        ];
    }
}
