<?php

use Amazon\Pay\API\Client;

class SC_Helper_AmazonPay
{
    /** @var int */
    const PAYMENT_ID = 999998;
    /** @var string */
    const PAYMENT_METHOD = 'Amazon Pay';
    /** @var string */
    const MODULE_CODE = 'amazonpay_v2';
    /** @var string */
    const LOG_FILE = DATA_REALDIR.'logs/amazonpay.log';
    /** @var string */
    const TEMPLATE_REALDIR = __DIR__.'/../../../templates';
    /** @var string[] */
    const HYPHEN = ['‐', '-', '‑', '⁃', '−', 'ｰ'];
    /**
     * @var array<string, string> 住所の必須項目と表示名
     *
     * 日本の住所の扱いは Amazon Pay FAQ (https://www.amazonpay-faq.jp/faq/QA-8) に従う.
     * - city は日本の住所では使わない (SANDBOX にだけ値が入る)
     * - addressLine1〜3 は少なくともどれか 1 つに値がある (addressLine1 が空のこともある)
     * - postalCode はハイフンの有無の両方がある
     */
    const REQUIRED_ADDRESS_FIELDS = [
        'name' => '氏名',
        'postalCode' => '郵便番号',
        'stateOrRegion' => '都道府県',
        'addressLine' => '住所',
    ];

    /**
     * @var array{public_key_id:string, private_key:string, region:string, sandbox: bool}
     */
    private $amazonpayConfig;

    public function __construct()
    {
        $this->amazonpayConfig = self::getConfig();
    }

    /**
     * @return array{public_key_id:string, private_key:string, region:string, sandbox: bool}
     */
    public static function getConfig(): array
    {
        return [
            'public_key_id' => (string)getenv('AMAZONPAY_PUBLIC_KEY_ID'),
            'private_key'   => (string)getenv('AMAZONPAY_PRIVATE_KEY'),
            'region'        => (string)strtolower(getenv('AMAZONPAY_REGION')),
            'sandbox'       => (bool)getenv('AMAZONPAY_SANDBOX')
        ];
    }

    /**
     * @return string
     */
    public function generateSignature(array $payload): string
    {
        $client = new Client($this->amazonpayConfig);
        $signature = $client->generateButtonSignature($payload);

        return $signature;
    }

    public function getCheckoutSession(string $checkoutSessionId): array
    {
        $client = new Client($this->amazonpayConfig);
        $result = $client->getCheckoutSession($checkoutSessionId);
        self::log(print_r($result, true));

        $response = json_decode($result['response'], true);
        if ($result['status'] === 200) {
            return $response;
        }

        throw new \Exception($response['message']);
    }

    public function updateCheckoutSession(string $checkoutSessionId, array $payload): array
    {
        $client = new Client($this->amazonpayConfig);
        $result = $client->updateCheckoutSession($checkoutSessionId, $payload);
        self::log(print_r($result, true));

        $response = json_decode($result['response'], true);
        if ($result['status'] === 200) {
            return $response;
        }

        throw new \Exception($response['message']);
    }

    public function completeCheckoutSession(string $checkoutSessionId, array $payload): array
    {
        $client = new Client($this->amazonpayConfig);
        $result = $client->completeCheckoutSession($checkoutSessionId, $payload);
        self::log(print_r($result, true));

        $response = json_decode($result['response'], true);
        if ($result['status'] === 200) {
            return $response;
        }

        throw new \Exception($response['message']);
    }
    // Example of buyer response
    //
    // $buyer = array (
    //     'buyerId' => 'amzn1.account.AFCEARACKEJ2GBSGXLDWBGLZH6TA',
    //     'name' => '大河内健太郎',
    //     'email' => 'ohkouchi@skirnir.dev',
    //     'postalCode' => '1530064',
    //     'countryCode' => 'JP',
    //     'phoneNumber' => '+0398765432',
    //     'shippingAddress' =>
    //     array (
    //         'name' => 'テスト姓名二',
    //         'addressLine1' => '目黒区下目黒1-8-1',
    //         'addressLine2' => NULL,
    //         'addressLine3' => NULL,
    //         'city' => NULL,
    //         'county' => NULL,
    //         'district' => NULL,
    //         'stateOrRegion' => 'Tokyo',
    //         'postalCode' => '1530064',
    //         'countryCode' => 'JP',
    //         'phoneNumber' => '‪0312345678',
    //     ),
    //     'billingAddress' =>
    //     array (
    //         'name' => '請求先テスト',
    //         'addressLine1' => '品川区上大崎 3-1-1',
    //         'addressLine2' => '目黒セントラルスクエア',
    //         'addressLine3' => NULL,
    //         'city' => NULL,
    //         'county' => NULL,
    //         'district' => NULL,
    //         'stateOrRegion' => '東京都',
    //         'postalCode' => '141-0021',
    //         'countryCode' => 'JP',
    //         'phoneNumber' => '+0398765432',
    //     ),
    //     'primeMembershipTypes' => NULL,
    // );

    /**
     * @param array{
     *     buyerId: string,
     *     name: string,
     *     email: string,
     *     billingAddress: array{
     *         postalCode: string,
     *         stateOrRegion: string,
     *         city: string,
     *         addressLine1: string,
     *         addressLine2: string,
     *         addressLine3: string,
     *         phoneNumber: string,
     *     }
     * } $buyer
     * @param array{
     *     customer_id?: int,
     *     order_name01?: string,
     * } $arrOrder
     * @return array{
     *     customer_id?: int,
     *     order_name01?: string,
     * }
     */
    public static function buyerToArrayOfOrder(array $buyer, array $arrOrder = []): array
    {
        $arrOrder['memo06'] = $buyer['buyer']['buyerId'];
        $arrOrder['order_name01'] = $buyer['buyer']['name'];
        $arrOrder['order_name02'] = '';
        $arrOrder['order_email'] = $buyer['buyer']['email'];
        $arrOrder['payment_id'] = self::PAYMENT_ID;
        $arrOrder['payment_method'] = self::PAYMENT_METHOD;
        if (!empty($buyer['billingAddress'])) {
            list($arrOrder['order_zip01'], $arrOrder['order_zip02']) = self::splitPostalCode($buyer['billingAddress']['postalCode'] ?? null);
            $arrOrder['order_pref'] = self::convertToPrefId($buyer['billingAddress']['stateOrRegion']);
            list($arrOrder['order_addr01'], $arrOrder['order_addr02'], $arrOrder['order_company_name']) = self::convertAddressLines($buyer['billingAddress']);
            if (array_key_exists('phoneNumber', $buyer['billingAddress']) && !empty($buyer['billingAddress']['phoneNumber'])) {
                list($arrOrder['order_tel01'], $arrOrder['order_tel02'], $arrOrder['order_tel03']) = self::splitPhoneNumber($buyer['billingAddress']['phoneNumber']);
            }
        }
        $arrOrder['memo07'] = $buyer['paymentPreferences'][0]['paymentDescriptor'];
        $objCustomer = new SC_Customer_Ex();
        if ($objCustomer->isLoginSuccess(true)) {
            $arrOrder['customer_id'] = $objCustomer->getValue('customer_id');
        } else {
            $arrOrder['customer_id'] = 0;
        }

        return $arrOrder;
    }

    public static function buyerToArrayOfShipping(array $buyer, array $arrShipping = []): array
    {
        if (!empty($buyer['shippingAddress'])) {
            $arrShipping['shipping_name01'] = $buyer['shippingAddress']['name'];
            $arrShipping['shipping_name02'] = '';

            list($arrShipping['shipping_zip01'], $arrShipping['shipping_zip02']) = self::splitPostalCode($buyer['shippingAddress']['postalCode'] ?? null);
            $arrShipping['shipping_pref'] = self::convertToPrefId($buyer['shippingAddress']['stateOrRegion']);
            list($arrShipping['shipping_addr01'], $arrShipping['shipping_addr02'], $arrShipping['shipping_company_name']) = self::convertAddressLines($buyer['shippingAddress']);
            if (array_key_exists('phoneNumber', $buyer['shippingAddress']) && !empty($buyer['shippingAddress']['phoneNumber'])) {
                list($arrShipping['shipping_tel01'], $arrShipping['shipping_tel02'], $arrShipping['shipping_tel03']) = self::splitPhoneNumber($buyer['shippingAddress']['phoneNumber']);
            }
        }

        return $arrShipping;
    }

    /**
     * Amazon の stateOrRegion を都道府県 ID に変換する.
     *
     * @return int|null 対応する都道府県がない場合は null
     */
    public static function convertToPrefId(?string $StateOrRegion): ?int
    {
        $prefs = [
            'Hokkaido' => 1,
            'Aomori' => 2,
            'Iwate' => 3,
            'Miyagi' => 4,
            'Akita' => 5,
            'Yamagata' => 6,
            'Fukushima' => 7,
            'Ibaragi' => 8,
            'Tochigi' => 9,
            'Gunma' => 10,
            'Saitama' => 11,
            'Chiba' => 12,
            'Tokyo' => 13,
            'Kanagawa' => 14,
            'Nigata' => 15,
            'Toyama' => 16,
            'Ishikawa' => 17,
            'Fukui' => 18,
            'Yamanashi' => 19,
            'Nagano' => 20,
            'Gifu' => 21,
            'Shizuoka' => 22,
            'Aichi' => 23,
            'Mie' => 24,
            'Shiga' => 25,
            'Kyoto' => 26,
            'Osaka' => 27,
            'Hyogo' => 28,
            'Nara' => 29,
            'Wakayama' => 30,
            'Tottori' => 31,
            'Shimane' => 32,
            'Okayama' => 33,
            'Hiroshima' => 34,
            'Yamaguchi' => 35,
            'Tokushima' => 36,
            'Kagawa' => 37,
            'Ehime' => 38,
            'Kochi' => 39,
            'Fukuoka' => 40,
            'Saga' => 41,
            'Nagasaki' => 42,
            'Kumamoto' => 43,
            'Oita' => 44,
            'Miyazaki' => 45,
            'Kagoshima' => 46,
            'Okinawa' => 47,
            'Hokkai' => 1,
            'Hokkai-do' => 1,
            'Aomori-ken' => 2,
            'Iwate-ken' => 3,
            'Miyagi-ken' => 4,
            'Akita-ken' => 5,
            'Yamagata-ken' => 6,
            'Fukushima-ken' => 7,
            'Ibaragi-ken' => 8,
            'Tochigi-ken' => 9,
            'Gunma-ken' => 10,
            'Saitama-ken' => 11,
            'Chiba-ken' => 12,
            'Tokyo-to' => 13,
            'Kanagawa-ken' => 14,
            'Nigata-ken' => 15,
            'Toyama-ken' => 16,
            'Ishikawa-ken' => 17,
            'Fukui-ken' => 18,
            'Yamanashi-ken' => 19,
            'Nagano-ken' => 20,
            'Gifu-ken' => 21,
            'Shizuoka-ken' => 22,
            'Aichi-ken' => 23,
            'Mie-ken' => 24,
            'Shiga-ken' => 25,
            'Kyoto-fu' => 26,
            'Osaka-fu' => 27,
            'Hyogo-ken' => 28,
            'Nara-ken' => 29,
            'Wakayama-ken' => 30,
            'Tottori-ken' => 31,
            'Shimane-ken' => 32,
            'Okayama-ken' => 33,
            'Hiroshima-ken' => 34,
            'Yamaguchi-ken' => 35,
            'Tokushima-ken' => 36,
            'Kagawa-ken' => 37,
            'Ehime-ken' => 38,
            'Kochi-ken' => 39,
            'Fukuoka-ken' => 40,
            'Saga-ken' => 41,
            'Nagasaki-ken' => 42,
            'Kumamoto-ken' => 43,
            'Oita-ken' => 44,
            'Miyazaki-ken' => 45,
            'Kagoshima-ken' => 46,
            'Okinawa-ken' => 47,
            '北海道' => 1,
            '青森県' => 2,
            '岩手県' => 3,
            '宮城県' => 4,
            '秋田県' => 5,
            '山形県' => 6,
            '福島県' => 7,
            '茨城県' => 8,
            '栃木県' => 9,
            '群馬県' => 10,
            '埼玉県' => 11,
            '千葉県' => 12,
            '東京都' => 13,
            '神奈川県' => 14,
            '新潟県' => 15,
            '富山県' => 16,
            '石川県' => 17,
            '福井県' => 18,
            '山梨県' => 19,
            '長野県' => 20,
            '岐阜県' => 21,
            '静岡県' => 22,
            '愛知県' => 23,
            '三重県' => 24,
            '滋賀県' => 25,
            '京都府' => 26,
            '大阪府' => 27,
            '兵庫県' => 28,
            '奈良県' => 29,
            '和歌山県' => 30,
            '鳥取県' => 31,
            '島根県' => 32,
            '岡山県' => 33,
            '広島県' => 34,
            '山口県' => 35,
            '徳島県' => 36,
            '香川県' => 37,
            '愛媛県' => 38,
            '高知県' => 39,
            '福岡県' => 40,
            '佐賀県' => 41,
            '長崎県' => 42,
            '熊本県' => 43,
            '大分県' => 44,
            '宮崎県' => 45,
            '鹿児島県' => 46,
            '沖縄県' => 47,
            '北海' => 1,
            '青森' => 2,
            '岩手' => 3,
            '宮城' => 4,
            '秋田' => 5,
            '山形' => 6,
            '福島' => 7,
            '茨城' => 8,
            '栃木' => 9,
            '群馬' => 10,
            '埼玉' => 11,
            '千葉' => 12,
            '東京' => 13,
            '神奈川' => 14,
            '新潟' => 15,
            '富山' => 16,
            '石川' => 17,
            '福井' => 18,
            '山梨' => 19,
            '長野' => 20,
            '岐阜' => 21,
            '静岡' => 22,
            '愛知' => 23,
            '三重' => 24,
            '滋賀' => 25,
            '京都' => 26,
            '大阪' => 27,
            '兵庫' => 28,
            '奈良' => 29,
            '和歌山' => 30,
            '鳥取' => 31,
            '島根' => 32,
            '岡山' => 33,
            '広島' => 34,
            '山口' => 35,
            '徳島' => 36,
            '香川' => 37,
            '愛媛' => 38,
            '高知' => 39,
            '福岡' => 40,
            '佐賀' => 41,
            '長崎' => 42,
            '熊本' => 43,
            '大分' => 44,
            '宮崎' => 45,
            '鹿児島' => 46,
            '沖縄' => 47
        ];

        return $prefs[(string) $StateOrRegion] ?? null;
    }

    /**
     * 会員登録・受注に必要な Amazon アカウントの情報のうち, 不足しているものを返す.
     *
     * 住所 (billingAddress / shippingAddress) は, 値がある場合だけ必須項目を確認する.
     * $requireBillingAddress が true のときは, 請求先住所そのものがない場合も不足として扱う.
     * 会員登録 (Amazon でログイン) では請求先住所が会員の住所になるため, 必ず true にする.
     * false にしたまま住所なしで会員を登録すると, Amazon Pay 以外のお支払い方法で
     * 住所なしの注文が完了してしまう.
     *
     * @param array{name?: ?string, email?: ?string, billingAddress?: ?array, shippingAddress?: ?array} $buyer
     * @param bool $requireBillingAddress 請求先住所そのものがない場合も不足として扱うか
     *
     * @return string[] 不足している項目の表示名
     */
    public static function findMissingBuyerData(array $buyer, bool $requireBillingAddress = false): array
    {
        $missing = [];
        if (self::isBlankValue($buyer['name'] ?? null)) {
            $missing[] = '氏名';
        }
        if (self::isBlankValue($buyer['email'] ?? null)) {
            $missing[] = 'メールアドレス';
        }
        foreach (['billingAddress' => '請求先住所', 'shippingAddress' => '配送先住所'] as $key => $label) {
            if (empty($buyer[$key])) {
                if ($key === 'billingAddress' && $requireBillingAddress) {
                    $missing[] = $label;
                }
                continue;
            }
            $address = $buyer[$key];
            foreach (self::REQUIRED_ADDRESS_FIELDS as $field => $fieldLabel) {
                if ($key === 'billingAddress' && $field === 'name') {
                    // 請求先の氏名は使わない
                    continue;
                }
                if ($field === 'addressLine') {
                    $value = self::convertAddressLines($address)[0];
                } else {
                    $value = $address[$field] ?? null;
                }
                if (self::isBlankValue($value)
                    || ($field === 'postalCode' && self::splitPostalCode($value)[1] === null)
                    || ($field === 'stateOrRegion' && self::convertToPrefId($value) === null)) {
                    $missing[] = $label.' ('.$fieldLabel.')';
                }
            }
        }

        return $missing;
    }

    /**
     * 不足している情報があれば, 具体的なエラー画面を表示して終了する.
     *
     * @param array{name?: ?string, email?: ?string, billingAddress?: ?array, shippingAddress?: ?array} $buyer
     * @param string $action 続けられない操作 (例: ログイン)
     * @param bool $requireBillingAddress 請求先住所そのものがない場合も不足として扱うか
     */
    public static function verifyBuyerData(array $buyer, string $buyerId, string $action, bool $requireBillingAddress = false): void
    {
        $missing = self::findMissingBuyerData($buyer, $requireBillingAddress);
        if (empty($missing)) {
            return;
        }
        // 個人情報はログに残さず, buyerId と不足した項目名だけを記録する
        self::log('Buyer data is missing: buyerId='.$buyerId.', fields='.implode(', ', $missing));

        $message = 'Amazon アカウントに次の情報が登録されていないため、'.$action.'を続けられません。<br />'
            .htmlspecialchars(implode('、', $missing), ENT_QUOTES, 'UTF-8').'<br />'
            .'Amazon アカウントの情報を登録してから再度お試しいただくか、Amazon Pay 以外の方法をご利用ください。';
        SC_Utils_Ex::sfDispSiteError(FREE_ERROR_MSG, '', true, $message);
    }

    /**
     * 郵便番号を 3 桁と 4 桁に分ける. ハイフンの有無の両方を受け付ける.
     *
     * @return array{0: ?string, 1: ?string} 7 桁の数字でない場合, 2 つ目は null
     */
    public static function splitPostalCode(?string $postalCode): array
    {
        // 全角の数字・記号・空白を半角にそろえてから, ハイフンと空白を除く
        $normalized = mb_convert_kana((string) $postalCode, 'as', 'UTF-8');
        $digits = str_replace(array_merge(self::HYPHEN, [' ']), '', $normalized);
        if (!preg_match('/\A[0-9]{7}\z/', $digits)) {
            return [$postalCode, null];
        }

        return [substr($digits, 0, 3), substr($digits, 3, 4)];
    }

    /**
     * 電話番号を 4 桁ずつ 3 つに分ける. 12 桁を越える分 (国番号付き等) は 3 つ目に足す.
     *
     * @return array{0: string, 1: string, 2: string}
     */
    public static function splitPhoneNumber(string $phoneNumber): array
    {
        $parts = str_split(str_replace(self::HYPHEN, '', $phoneNumber), 4);

        return [$parts[0] ?? '', $parts[1] ?? '', implode('', array_slice($parts, 2))];
    }

    /**
     * addressLine1〜3 を住所1・住所2・会社名 (addr01, addr02, company_name) に振り分ける.
     *
     * addressLine1 が空の場合は, 値のある行を住所1 に詰める. city は使わない.
     *
     * @return array{0: ?string, 1: ?string, 2: ?string}
     */
    public static function convertAddressLines(array $address): array
    {
        $line1 = $address['addressLine1'] ?? null;
        $line2 = $address['addressLine2'] ?? null;
        $line3 = $address['addressLine3'] ?? null;
        if (!self::isBlankValue($line1)) {
            return [$line1, $line2, $line3];
        }
        if (!self::isBlankValue($line2)) {
            return [$line2, null, $line3];
        }

        return [$line3, null, null];
    }

    /**
     * @param mixed $value
     */
    private static function isBlankValue($value): bool
    {
        return !is_string($value) || trim($value) === '';
    }

    /**
     * 文字列に含まれる buyerToken などのトークン (JWT / JWE の形式) を伏せ, 1 行に収める.
     */
    private static function maskToken(string $value): string
    {
        $masked = preg_replace('/eyJ[A-Za-z0-9_\-]*(?:\.[A-Za-z0-9_\-]*){2,4}/', '<TOKEN>', $value);
        $masked = preg_replace('/\s+/', ' ', (string) $masked);

        return mb_substr((string) $masked, 0, 500, 'UTF-8');
    }

    public static function log($message): void
    {
        GC_Utils_Ex::gfPrintLog($message, self::LOG_FILE);
    }

    public static function getTemplatePath(string $name): string
    {
        $path = self::TEMPLATE_REALDIR.'/'.$name.'.tpl';
        if (!file_exists($path)) {

            return self::TEMPLATE_REALDIR.'/dummy.tpl';
        }

        return $path;
    }

    public static function generatePayloadByCheckout(string $key = ''): array
    {
        return [
            'webCheckoutDetails' => [
                'checkoutReviewReturnUrl' => HTTPS_URL.'shopping/amazonpay.php?mode=processCheckout&cartKey='.$key
            ],
            'paymentDetails' => [
                'allowOvercharge' => true
            ],
            'storeId' => getenv('AMAZONPAY_STORE_ID'),
            'scopes' => ['name', 'email', 'phoneNumber', 'billingAddress'],
            // イレギュラーな都道府県名を禁止したい場合は以下を有効にする
            // 'deliverySpecifications' => [
            //     'addressRestrictions' => [
            //         'type' => 'Allowed',
            //         'restrictions' => [
            //             'JP' => [
            //                 'statesOrRegions' => ['北海道','青森県','岩手県','宮城県','秋田県','山形県','福島県','茨城県','栃木県','群馬県','埼玉県','千葉県','東京都','神奈川県','新潟県','富山県','石川県','福井県','山梨県','長野県','岐阜県','静岡県','愛知県','三重県','滋賀県','京都府','大阪府','兵庫県','奈良県','和歌山県','鳥取県','島根県','岡山県','広島県','山口県','徳島県','香川県','愛媛県','高知県','福岡県','佐賀県','長崎県','熊本県','大分県','宮崎県','鹿児島県','沖縄県'],
            //             ],
            //         ],
            //     ],
            // ],
        ];
    }
    /**
     * @param int[] $cartKeys
     */
    public static function generatePayloadByCart(array $cartKeys): array
    {
        $payload = [];
        foreach ($cartKeys as $key) {
            $payload[$key] = self::generatePayloadByCheckout($key);
        }

        return $payload;
    }

    public static function generatePayloadByLogin(string $signInReturnUrl): array
    {
        return [
            'signInReturnUrl' => $signInReturnUrl,
            'storeId' => getenv('AMAZONPAY_STORE_ID'),
            'signInScopes' => [
                'name', 'email', 'billingAddress', 'shippingAddress', 'phoneNumber'
            ]
        ];
    }

    public function generateSignatureByCart(array $payloads): array
    {
        $signature = [];
        foreach ($payloads as $key => $payload) {
            $signature[$key] = $this->generateSignature($payload);
        }

        return $signature;
    }

    /**
     * buyerToken から購入者の情報を取得する.
     *
     * 取得できなかった場合はエラー画面を表示する (verifyBuyerResponse()).
     */
    public function getBuyer(string $buyerToken): array
    {
        $client = new Client($this->amazonpayConfig);
        $result = $client->getBuyer($buyerToken);

        return self::verifyBuyerResponse($result);
    }

    /**
     * getBuyer API の応答から購入者の情報を返す. 取得できなかった場合はエラー画面を表示する.
     *
     * 呼び出し側 (パッチ) は空の配列で SITE_LOGIN_ERROR (メールアドレスもしくはパスワードが正しくありません)
     * を表示するが, Amazon アカウントでのログインには合わないため, ここで理由に合った案内を表示する.
     * getBuyer が失敗する原因は住所だけとは限らないので (Amazon アカウントの住所が別のアカウントに
     * 紐付いている例があった), 住所の確認を促すにとどめる.
     *
     * @param array{status?: int, response?: string, request_id?: string} $result Client::getBuyer() の戻り値
     */
    public static function verifyBuyerResponse(array $result): array
    {
        $buyer = self::parseBuyerResponse($result);
        if (empty($buyer)) {
            $message = 'Amazon アカウントの情報を取得できなかったため、Amazon アカウントでのログインを続けられません。<br />'
                .'Amazon アカウントに登録されている住所をご確認のうえ再度お試しいただくか、Amazon Pay 以外の方法をご利用ください。';
            SC_Utils_Ex::sfDispSiteError(FREE_ERROR_MSG, '', true, $message);
        }

        return $buyer;
    }

    /**
     * getBuyer API の応答を確かめ, 購入者の情報を返す.
     *
     * 不正・期限切れの buyerToken ではエラーの JSON (reasonCode, message) が返る.
     * これをそのまま返すと, 空でないため呼び出し側の empty() を通り抜け,
     * buyerId のない購入者として扱われてしまう. HTTP 200 以外の応答と,
     * buyerId と email のない応答は, 取得できなかったものとして空の配列を返す.
     *
     * @param array{status?: int, response?: string} $result Client::getBuyer() の戻り値
     */
    public static function parseBuyerResponse(array $result): array
    {
        $status = $result['status'] ?? null;
        $response = json_decode((string) ($result['response'] ?? ''), true);

        if ($status !== 200) {
            // 理由を調べられるよう, reasonCode と message, Amazon Pay に問い合わせるときの request_id を記録する.
            // 応答全体は記録しない. message に送った buyerToken が入ることがあるため伏せる
            $reasonCode = is_array($response) && is_string($response['reasonCode'] ?? null) ? $response['reasonCode'] : '';
            $message = is_array($response) && is_string($response['message'] ?? null) ? self::maskToken($response['message']) : '';
            $requestId = is_string($result['request_id'] ?? null) ? $result['request_id'] : '';
            self::log('Failed to get buyer: status='.var_export($status, true).', reasonCode='.$reasonCode
                .', message='.$message.', requestId='.$requestId);

            return [];
        }

        if (!is_array($response) || self::isBlankValue($response['buyerId'] ?? null) || self::isBlankValue($response['email'] ?? null)) {
            self::log('Failed to get buyer: buyerId or email is missing');

            return [];
        }

        return $response;
    }

    public function findCustomer(string $buyer_id, string $email): ?array
    {
        $objQuery = SC_Query_Ex::getSingletonInstance();
        return $objQuery->getRow('*', 'dtb_customer', '(amazonpay_buyer_id = ? OR email = ?) AND del_flg = 0 ', [$buyer_id, $email]);
    }

    public function registerCustomer(array $buyer, string $buyer_id): void
    {
        // 請求先住所が会員の住所になるため, 住所のないアカウントではログインさせない
        self::verifyBuyerData($buyer, $buyer_id, 'Amazon アカウントでのログイン', true);

        $objQuery = SC_Query_Ex::getSingletonInstance();
        $arrCustomer = [];
        $arrCustomer['name01'] = $buyer['name'];
        $arrCustomer['name02'] = '　';
        $arrCustomer['email'] = $buyer['email'];
        if (!empty($buyer['billingAddress'])) {
            list($arrCustomer['zip01'], $arrCustomer['zip02']) = self::splitPostalCode($buyer['billingAddress']['postalCode'] ?? null);
            $arrCustomer['pref'] = self::convertToPrefId($buyer['billingAddress']['stateOrRegion']);
            list($arrCustomer['addr01'], $arrCustomer['addr02'], $arrCustomer['company_name']) = self::convertAddressLines($buyer['billingAddress']);
            if (array_key_exists('phoneNumber', $buyer['billingAddress']) && !empty($buyer['billingAddress']['phoneNumber'])) {
                list($arrCustomer['tel01'], $arrCustomer['tel02'], $arrCustomer['tel03']) = self::splitPhoneNumber($buyer['billingAddress']['phoneNumber']);
            }
        }
        $arrCustomer['amazonpay_buyer_id'] = $buyer_id;
        $arrCustomer['secret_key'] = SC_Helper_Customer_Ex::sfGetUniqSecretKey();
        $arrCustomer['status'] = 2;

        $existCustomer = $this->findCustomer($buyer_id, $arrCustomer['email']);

        if (empty($existCustomer)) {
            $arrCustomer['customer_id'] = SC_Helper_Customer_Ex::sfEditCustomerData($arrCustomer);
        } else {
            $arrCustomer['customer_id'] = SC_Helper_Customer_Ex::sfEditCustomerData($arrCustomer, $existCustomer['customer_id']);
        }

        $arrOtherDeliv = $objQuery->getRow('*', 'dtb_other_deliv', 'customer_id = ? AND amazonpay_shipping_address_flg = ?', [$arrCustomer['customer_id'], 1]);

        if (!empty($buyer['shippingAddress'])) {
            $arrOtherDeliv['name01'] = $buyer['shippingAddress']['name'];
            $arrOtherDeliv['name02'] = '';

            list($arrOtherDeliv['zip01'], $arrOtherDeliv['zip02']) = self::splitPostalCode($buyer['shippingAddress']['postalCode'] ?? null);
            $arrOtherDeliv['pref'] = self::convertToPrefId($buyer['shippingAddress']['stateOrRegion']);
            list($arrOtherDeliv['addr01'], $arrOtherDeliv['addr02'], $arrOtherDeliv['company_name']) = self::convertAddressLines($buyer['shippingAddress']);
            if (array_key_exists('phoneNumber', $buyer['shippingAddress']) && !empty($buyer['shippingAddress']['phoneNumber'])) {
                list($arrOtherDeliv['tel01'], $arrOtherDeliv['tel02'], $arrOtherDeliv['tel03']) = self::splitPhoneNumber($buyer['shippingAddress']['phoneNumber']);
            }
        }
        $arrOtherDeliv['amazonpay_shipping_address_flg'] = 1;
        $arrOtherDeliv['customer_id'] = $arrCustomer['customer_id'];

        $objAddress = new SC_Helper_Address_Ex();
        $objAddress->registAddress($arrOtherDeliv);
    }
}
