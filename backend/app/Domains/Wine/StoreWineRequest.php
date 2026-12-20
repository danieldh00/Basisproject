<?php

namespace App\Domains\Wine;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A wine added by hand in the app. Same rules as the MCP tool (WineInput); the photo can also be uploaded as `image`
 * (base64 of the photo the phone shrank), never together with a link. Claude fills in the taste profile later.
 */
final class StoreWineRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = WineInput::rules(true);
        $rules['image_url'] = ['sometimes', 'string', 'max:1000', 'url:https', 'regex:#^https://[^\s/@]+(:443)?(/\S*)?$#i', 'prohibits:image'];
        // 8 MB of base64 is the PHP post limit; ReportImage cuts the decoded bytes at 5 MB.
        $rules['image'] = ['sometimes', 'string', 'max:7000000'];

        return $rules;
    }
}
