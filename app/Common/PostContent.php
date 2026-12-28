<?php

namespace App\Common;

use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;

final class PostContent
{
    public const HTML = 0;

    public const TEXT = 1;

    public const BBCODE = 2;

    public const MIXED = 3;

    public static function acceptsLegacyWrites(): bool
    {
        return now('Asia/Shanghai')->lt('2027-01-01 00:00:00');
    }

    public static function replyVersion(Request $request): int
    {
        $version = $request->input('content_version', self::TEXT);
        if ($version === self::BBCODE || $version === '2') {
            return self::BBCODE;
        }
        if (($version === self::TEXT || $version === '1') && self::acceptsLegacyWrites()) {
            return self::TEXT;
        }

        throw new HttpResponseException(response()->json([
            'code' => ResponseCode::PARAM_FAILED,
            'message' => '不支持此回复格式，请刷新页面或更新客户端后再试。',
        ]));
    }

    public static function escape(?string $text): string
    {
        return addcslashes($text ?? '', '\\[]');
    }
}
