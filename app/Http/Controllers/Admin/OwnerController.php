<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SearchOwnersRequest;
use App\Http\Resources\Admin\OwnerResource;
use App\Models\User;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class OwnerController extends Controller
{
    private const int LIMIT = 20;

    /** 名前か電話番号の一部で、登録済みの飼い主を探す。数字とハイフンだけなら電話番号とみなす */
    public function search(SearchOwnersRequest $request): AnonymousResourceCollection
    {
        $keyword = $request->keyword();
        $digits = str_replace('-', '', $keyword);

        // strpos は「何文字目に含まれるか」を返す。LIKE と違い、% や _ もただの文字として探せる
        $owners = User::query()
            ->where('role', UserRole::Owner)
            ->when(
                ctype_digit($digits),
                fn ($query) => $query->whereRaw("strpos(replace(phone, '-', ''), ?) > 0", [$digits]),
                fn ($query) => $query->whereRaw("strpos(translate(name, ' 　', ''), ?) > 0", [$keyword]),
            )
            ->orderBy('name')
            ->orderBy('id')
            ->limit(self::LIMIT)
            ->get();

        return OwnerResource::collection($owners);
    }
}
