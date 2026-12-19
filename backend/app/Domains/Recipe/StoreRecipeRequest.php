<?php

namespace App\Domains\Recipe;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A recipe written by hand in the app (owner only). Same rules as the MCP tool (RecipeInput), except the photo: it comes
 * either as a link (`image_url`, downloaded by the queue worker) or as an upload (`image`, base64 of the photo the
 * phone shrank), never both.
 */
final class StoreRecipeRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = RecipeInput::rules(true);
        $rules['image_url'] = ['required_without:image', 'prohibits:image', 'string', 'max:1000', 'url:https', 'regex:#^https://[^\s/@]+(:443)?(/\S*)?$#i'];
        // 8 MB of base64 is the PHP post limit; ReportImage cuts the decoded bytes at 5 MB.
        $rules['image'] = ['required_without:image_url', 'string', 'max:7000000'];

        return $rules;
    }
}
