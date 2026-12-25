<?php

namespace App\Domains\Mcp\Tools\Wines;

use App\Domains\Mcp\McpRoles;
use App\Domains\Wine\TasteProfile;
use App\Domains\Wine\TasteQuiz;
use App\Domains\Wine\WineCatalog;
use App\Domains\Wine\WineQuiz;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[Name('get-taste-profile')]
#[Description('The wine taste of the owner, built from the verdicts on the wines they drank: average traits of liked and disliked wines, grapes, regions, aromas and price they like or avoid, wines to buy again and to skip. Use it when they send a photo of a bottle in a shop: look the wine up and compare its traits with this profile, and say plainly whether it fits and why. "confidence" says how much the profile can be trusted (none under 3 rated wines, preliminary under 8). "quiz" is a starting profile from their taste quiz (traits 1 to 5 from everyday food and drink, kinds of wine they liked), or null; use it while confidence is none or preliminary, and let the verdicts win once they disagree. The owner does not know wine vocabulary: answer in plain words.')]
final class GetTasteProfileTool extends Tool
{
    public function shouldRegister(): bool
    {
        return McpRoles::cook();
    }

    public function handle(Request $request, WineCatalog $catalog, TasteProfile $profile): Response
    {
        $quiz = WineQuiz::forUser($request->user()?->getAuthIdentifier());

        return Response::json(['taste' => $profile->build($catalog->rated()) + ['quiz' => $quiz === null ? null : TasteQuiz::result($quiz->answers)]]);
    }
}
