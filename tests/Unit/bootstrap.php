<?php

/*
 * ユニットテスト用の bootstrap.
 *
 * EC-CUBE 本体は DB への接続が前提のため読み込まない. SC_Helper_AmazonPay が使う
 * 定数と EC-CUBE のクラスを, テストに必要な最小限の stub で用意する.
 */

require __DIR__.'/../../vendor/autoload.php';

defined('DATA_REALDIR') || define('DATA_REALDIR', sys_get_temp_dir().'/');
defined('HTTPS_URL') || define('HTTPS_URL', 'https://example.com/');
defined('FREE_ERROR_MSG') || define('FREE_ERROR_MSG', 999);

/**
 * sfDispSiteError() で投げる例外. 本体はエラー画面を表示して exit する.
 */
class SiteErrorException extends \RuntimeException
{
}

class SC_Utils_Ex
{
    public static function sfDispSiteError($type, $objSiteSess = '', $return_top = false, $err_msg = '')
    {
        throw new SiteErrorException((string) $err_msg, (int) $type);
    }
}

class GC_Utils_Ex
{
    /** @var string[] */
    public static $logs = [];

    public static function gfPrintLog($mess, $path = '', $verbose = false)
    {
        self::$logs[] = (string) $mess;
    }
}

class SC_Customer_Ex
{
    /** @var int|null ログイン中の会員 ID. null は未ログイン */
    public static $customerId = null;

    public function isLoginSuccess($dont_check_email_mobile = false)
    {
        return self::$customerId !== null;
    }

    public function getValue($key)
    {
        return $key === 'customer_id' ? self::$customerId : null;
    }
}
