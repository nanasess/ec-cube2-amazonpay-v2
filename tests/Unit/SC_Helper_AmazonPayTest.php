<?php

use PHPUnit\Framework\TestCase;

/**
 * SC_Helper_AmazonPay のうち, DB を使わない処理のテスト.
 *
 * 住所の形式は Amazon Pay FAQ (https://www.amazonpay-faq.jp/faq/QA-8) に従う.
 * PHPUnit 9 (PHP 7.4) と 10 以降の両方で動くよう, データプロバイダは
 * アノテーションと属性の両方で指定する (PHP 7.4 では #[...] はコメントになる).
 */
class SC_Helper_AmazonPayTest extends TestCase
{
    protected function setUp(): void
    {
        GC_Utils_Ex::$logs = [];
        SC_Customer_Ex::$customerId = null;
        putenv('AMAZONPAY_STORE_ID=amzn1.application-oa2-client.test');
    }

    /**
     * 日本の住所の典型 (city は null, 市区町村は addressLine1 に入る).
     */
    private static function address(array $override = []): array
    {
        return array_merge([
            'name' => '配送先 太郎',
            'addressLine1' => '目黒区下目黒1-8-1',
            'addressLine2' => null,
            'addressLine3' => null,
            'city' => null,
            'county' => null,
            'district' => null,
            'stateOrRegion' => '東京都',
            'postalCode' => '153-0064',
            'countryCode' => 'JP',
            'phoneNumber' => '0312345678',
        ], $override);
    }

    private static function buyer(array $override = []): array
    {
        return array_merge([
            'buyerId' => 'amzn1.account.TEST',
            'name' => '購入者 太郎',
            'email' => 'buyer@example.com',
            'billingAddress' => self::address(['name' => '請求先 太郎']),
            'shippingAddress' => self::address(),
        ], $override);
    }

    public static function postalCodeProvider(): array
    {
        return [
            'ハイフンあり' => ['153-0064', ['153', '0064']],
            'ハイフンなし' => ['1530064', ['153', '0064']],
            '全角・前後に空白' => [' １５３－００６４ ', ['153', '0064']],
            '長音記号のハイフン' => ['153ｰ0064', ['153', '0064']],
            '6 桁' => ['153-006', ['153-006', null]],
            '数字以外を含む' => ['153-006A', ['153-006A', null]],
            '空文字' => ['', ['', null]],
            'null' => [null, [null, null]],
        ];
    }

    /**
     * @dataProvider postalCodeProvider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('postalCodeProvider')]
    public function testSplitPostalCode(?string $postalCode, array $expected): void
    {
        $this->assertSame($expected, SC_Helper_AmazonPay::splitPostalCode($postalCode));
    }

    public static function phoneNumberProvider(): array
    {
        return [
            '10 桁' => ['0312345678', ['0312', '3456', '78']],
            'ハイフンあり' => ['03-1234-5678', ['0312', '3456', '78']],
            '11 桁' => ['090-1234-5678', ['0901', '2345', '678']],
            '12 桁' => ['+81312345678', ['+813', '1234', '5678']],
            '12 桁を越える (国番号付き)' => ['+819012345678', ['+819', '0123', '45678']],
            '4 桁以下' => ['110', ['110', '', '']],
        ];
    }

    /**
     * @dataProvider phoneNumberProvider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('phoneNumberProvider')]
    public function testSplitPhoneNumber(string $phoneNumber, array $expected): void
    {
        $this->assertSame($expected, SC_Helper_AmazonPay::splitPhoneNumber($phoneNumber));
    }

    public static function addressLinesProvider(): array
    {
        return [
            '住所1〜3 あり' => [
                ['addressLine1' => '品川区上大崎3-1-1', 'addressLine2' => '目黒セントラルスクエア', 'addressLine3' => '株式会社テスト'],
                ['品川区上大崎3-1-1', '目黒セントラルスクエア', '株式会社テスト'],
            ],
            '住所1 が空なら住所2 を詰める' => [
                ['addressLine1' => '', 'addressLine2' => '下目黒1-8-1', 'addressLine3' => '201号室'],
                ['下目黒1-8-1', null, '201号室'],
            ],
            '住所3 だけ' => [
                ['addressLine1' => null, 'addressLine2' => ' ', 'addressLine3' => '目黒セントラルスクエア'],
                ['目黒セントラルスクエア', null, null],
            ],
            'city は使わない' => [
                ['city' => '目黒区', 'addressLine1' => '目黒区下目黒1-8-1'],
                ['目黒区下目黒1-8-1', null, null],
            ],
            'キーがない' => [
                [],
                [null, null, null],
            ],
        ];
    }

    /**
     * @dataProvider addressLinesProvider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('addressLinesProvider')]
    public function testConvertAddressLines(array $address, array $expected): void
    {
        $this->assertSame($expected, SC_Helper_AmazonPay::convertAddressLines($address));
    }

    public function testConvertToPrefIdWithJapaneseNames(): void
    {
        $prefs = [
            '北海道', '青森県', '岩手県', '宮城県', '秋田県', '山形県', '福島県', '茨城県', '栃木県', '群馬県',
            '埼玉県', '千葉県', '東京都', '神奈川県', '新潟県', '富山県', '石川県', '福井県', '山梨県', '長野県',
            '岐阜県', '静岡県', '愛知県', '三重県', '滋賀県', '京都府', '大阪府', '兵庫県', '奈良県', '和歌山県',
            '鳥取県', '島根県', '岡山県', '広島県', '山口県', '徳島県', '香川県', '愛媛県', '高知県', '福岡県',
            '佐賀県', '長崎県', '熊本県', '大分県', '宮崎県', '鹿児島県', '沖縄県',
        ];
        foreach ($prefs as $i => $pref) {
            $this->assertSame($i + 1, SC_Helper_AmazonPay::convertToPrefId($pref), $pref);
        }
    }

    public static function prefProvider(): array
    {
        return [
            'ローマ字' => ['Tokyo', 13],
            'ローマ字 + 接尾辞' => ['Tokyo-to', 13],
            '都道府県を省略' => ['東京', 13],
            '北海道 (ローマ字 + 接尾辞)' => ['Hokkai-do', 1],
            '大阪府 (ローマ字 + 接尾辞)' => ['Osaka-fu', 27],
            '対応なし' => ['Foo', null],
            '空文字' => ['', null],
            'null' => [null, null],
        ];
    }

    /**
     * @dataProvider prefProvider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('prefProvider')]
    public function testConvertToPrefId(?string $stateOrRegion, ?int $expected): void
    {
        $this->assertSame($expected, SC_Helper_AmazonPay::convertToPrefId($stateOrRegion));
    }

    public static function missingBuyerDataProvider(): array
    {
        return [
            '日本の住所の典型 (city は null)' => [self::buyer(), []],
            'ハイフンなしの郵便番号' => [self::buyer(['billingAddress' => self::address(['postalCode' => '1530064'])]), []],
            '住所3 だけ' => [
                self::buyer(['shippingAddress' => self::address(['addressLine1' => '', 'addressLine3' => '目黒セントラルスクエア'])]),
                [],
            ],
            '住所がない (キーなし)' => [['name' => 'A', 'email' => 'a@example.com'], []],
            '住所が null (ギフトカードのみ等)' => [self::buyer(['billingAddress' => null, 'shippingAddress' => null]), []],
            '請求先の氏名は確かめない' => [self::buyer(['billingAddress' => self::address(['name' => null])]), []],
            '氏名・メールアドレスなし' => [self::buyer(['name' => ' ', 'email' => null]), ['氏名', 'メールアドレス']],
            'city だけあって住所1〜3 が空' => [
                self::buyer(['billingAddress' => self::address(['city' => '目黒区', 'addressLine1' => ''])]),
                ['請求先住所 (住所)'],
            ],
            '#64 請求先の項目がすべて空' => [
                self::buyer(['billingAddress' => ['postalCode' => '', 'stateOrRegion' => '', 'city' => '', 'addressLine1' => '']]),
                ['請求先住所 (郵便番号)', '請求先住所 (都道府県)', '請求先住所 (住所)'],
            ],
            '対応のない都道府県・不正な郵便番号・配送先の氏名なし' => [
                self::buyer([
                    'billingAddress' => self::address(['stateOrRegion' => 'Foo']),
                    'shippingAddress' => self::address(['name' => '', 'postalCode' => '153-006']),
                ]),
                ['請求先住所 (都道府県)', '配送先住所 (氏名)', '配送先住所 (郵便番号)'],
            ],
        ];
    }

    /**
     * @dataProvider missingBuyerDataProvider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('missingBuyerDataProvider')]
    public function testFindMissingBuyerData(array $buyer, array $expected): void
    {
        $this->assertSame($expected, SC_Helper_AmazonPay::findMissingBuyerData($buyer));
    }

    public function testVerifyBuyerDataPassesWhenNothingIsMissing(): void
    {
        SC_Helper_AmazonPay::verifyBuyerData(self::buyer(), 'amzn1.account.TEST', 'ログイン');

        $this->assertSame([], GC_Utils_Ex::$logs);
    }

    public function testVerifyBuyerDataShowsMissingFieldsWithoutLoggingPersonalData(): void
    {
        $buyer = self::buyer(['billingAddress' => self::address(['addressLine1' => '', 'postalCode' => ''])]);

        try {
            SC_Helper_AmazonPay::verifyBuyerData($buyer, 'amzn1.account.TEST', 'Amazon アカウントでのログイン');
            $this->fail('エラー画面が表示されていない');
        } catch (SiteErrorException $e) {
            $this->assertSame(FREE_ERROR_MSG, $e->getCode());
            $this->assertStringContainsString('Amazon アカウントでのログインを続けられません', $e->getMessage());
            $this->assertStringContainsString('請求先住所 (郵便番号)、請求先住所 (住所)', $e->getMessage());
        }

        $this->assertCount(1, GC_Utils_Ex::$logs);
        $log = GC_Utils_Ex::$logs[0];
        $this->assertStringContainsString('buyerId=amzn1.account.TEST', $log);
        $this->assertStringContainsString('請求先住所 (郵便番号)', $log);
        foreach (['購入者 太郎', 'buyer@example.com', '目黒区', '0312345678'] as $personalData) {
            $this->assertStringNotContainsString($personalData, $log);
        }
    }

    public static function missingBillingAddressProvider(): array
    {
        return [
            '請求先住所が null' => [self::buyer(['billingAddress' => null])],
            '請求先住所のキーなし' => [['name' => '購入者 太郎', 'email' => 'buyer@example.com']],
            '請求先住所が空配列' => [self::buyer(['billingAddress' => []])],
        ];
    }

    /**
     * 会員登録 (Amazon でログイン) では, 請求先住所そのものがない場合も不足として扱う.
     *
     * @dataProvider missingBillingAddressProvider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('missingBillingAddressProvider')]
    public function testFindMissingBuyerDataRequiresBillingAddress(array $buyer): void
    {
        $this->assertSame(['請求先住所'], SC_Helper_AmazonPay::findMissingBuyerData($buyer, true));
    }

    public function testFindMissingBuyerDataRequiresOnlyBillingAddress(): void
    {
        // 請求先住所があれば, 配送先住所がなくても不足にしない
        $this->assertSame([], SC_Helper_AmazonPay::findMissingBuyerData(self::buyer(['shippingAddress' => null]), true));
        // 請求先住所の項目の確認は, 必須にしない場合と同じ
        $this->assertSame(
            ['請求先住所 (郵便番号)'],
            SC_Helper_AmazonPay::findMissingBuyerData(self::buyer(['billingAddress' => self::address(['postalCode' => ''])]), true)
        );
    }

    /**
     * 住所のない Amazon アカウントでは会員を登録せず, エラー画面を表示する (aka-bane/aka-bane.com#273).
     *
     * 住所のない会員が登録されると, Amazon Pay 以外のお支払い方法で住所なし・送料 0 円の注文が完了してしまう.
     * 確認は DB に触る前に行うため, DB なしで確かめられる (確認が外れると SC_Query_Ex がなく Error になる).
     *
     * @dataProvider missingBillingAddressProvider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('missingBillingAddressProvider')]
    public function testRegisterCustomerRejectsBuyerWithoutBillingAddress(array $buyer): void
    {
        $objAmazonPay = new SC_Helper_AmazonPay();

        try {
            $objAmazonPay->registerCustomer($buyer, 'amzn1.account.TEST');
            $this->fail('エラー画面が表示されていない');
        } catch (SiteErrorException $e) {
            $this->assertSame(FREE_ERROR_MSG, $e->getCode());
            $this->assertStringContainsString('Amazon アカウントでのログインを続けられません', $e->getMessage());
            $this->assertStringContainsString('請求先住所', $e->getMessage());
        }

        $this->assertSame(['Buyer data is missing: buyerId=amzn1.account.TEST, fields=請求先住所'], GC_Utils_Ex::$logs);
    }

    public function testParseBuyerResponseReturnsBuyer(): void
    {
        $buyer = self::buyer();

        $this->assertSame($buyer, SC_Helper_AmazonPay::parseBuyerResponse([
            'status' => 200,
            'response' => json_encode($buyer),
        ]));
        $this->assertSame([], GC_Utils_Ex::$logs);
    }

    /**
     * getBuyer API が失敗すると (不正・期限切れの buyerToken など), エラーの JSON が返る.
     * 空の配列を返さないと, 呼び出し側が buyerId のない購入者で registerCustomer() を呼び TypeError になる.
     */
    public function testParseBuyerResponseReturnsEmptyOnError(): void
    {
        $this->assertSame([], SC_Helper_AmazonPay::parseBuyerResponse([
            'status' => 400,
            'response' => json_encode(['reasonCode' => 'InvalidParameterValue', 'message' => 'The value provided for buyerToken is invalid.']),
            'request_id' => 'a1b2c3d4-0000-0000-0000-000000000000',
        ]));
        $this->assertSame([
            'Failed to get buyer: status=400, reasonCode=InvalidParameterValue, message=The value provided for buyerToken is invalid., requestId=a1b2c3d4-0000-0000-0000-000000000000',
        ], GC_Utils_Ex::$logs);
    }

    /**
     * message に送った buyerToken が入っていても, ログには残さない.
     */
    public function testParseBuyerResponseMasksTokenInMessage(): void
    {
        $token = 'eyJ6aXAiOiJERUYiLCJlbmMiOiJBMjU2R0NNIn0.j9Gcz7RoOKpa5_gy1DW8.8GfBxIyYB0yyqMVZ.vmMtseMZejJr6PSu-Bje.0KoSrhz5IClYsbcAjWX9Aw';

        SC_Helper_AmazonPay::parseBuyerResponse([
            'status' => 400,
            'response' => json_encode(['reasonCode' => 'InvalidParameterValue', 'message' => "The value '".$token."' provided for\nbuyerToken is invalid."]),
        ]);

        $this->assertSame([
            "Failed to get buyer: status=400, reasonCode=InvalidParameterValue, message=The value '<TOKEN>' provided for buyerToken is invalid., requestId=",
        ], GC_Utils_Ex::$logs);
    }

    public function testVerifyBuyerResponseReturnsBuyer(): void
    {
        $buyer = self::buyer();

        $this->assertSame($buyer, SC_Helper_AmazonPay::verifyBuyerResponse([
            'status' => 200,
            'response' => json_encode($buyer),
        ]));
    }

    /**
     * getBuyer が失敗したときは, メールアドレスとパスワードのログインエラーではなく, Amazon アカウントでのログインの案内を表示する.
     */
    public function testVerifyBuyerResponseShowsErrorOnFailure(): void
    {
        try {
            SC_Helper_AmazonPay::verifyBuyerResponse([
                'status' => 400,
                'response' => json_encode(['reasonCode' => 'InvalidParameterValue', 'message' => 'invalid']),
            ]);
            $this->fail('エラー画面が表示されていない');
        } catch (SiteErrorException $e) {
            $this->assertSame(FREE_ERROR_MSG, $e->getCode());
            $this->assertSame(
                'Amazon アカウントの情報を取得できなかったため、Amazon アカウントでのログインを続けられません。<br />'
                .'Amazon アカウントに登録されている住所をご確認のうえ再度お試しいただくか、Amazon Pay 以外の方法をご利用ください。',
                $e->getMessage()
            );
        }

        $this->assertSame(['Failed to get buyer: status=400, reasonCode=InvalidParameterValue, message=invalid, requestId='], GC_Utils_Ex::$logs);
    }

    public static function incompleteBuyerResponseProvider(): array
    {
        return [
            'buyerId なし' => [json_encode(['email' => 'buyer@example.com'])],
            'email なし' => [json_encode(['buyerId' => 'amzn1.account.TEST'])],
            'buyerId が null' => [json_encode(['buyerId' => null, 'email' => 'buyer@example.com'])],
            'JSON でない' => ['<html></html>'],
        ];
    }

    /**
     * @dataProvider incompleteBuyerResponseProvider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('incompleteBuyerResponseProvider')]
    public function testParseBuyerResponseReturnsEmptyWithoutBuyerIdOrEmail(string $response): void
    {
        $this->assertSame([], SC_Helper_AmazonPay::parseBuyerResponse(['status' => 200, 'response' => $response]));
        $this->assertSame(['Failed to get buyer: buyerId or email is missing'], GC_Utils_Ex::$logs);
    }

    public function testBuyerToArrayOfShipping(): void
    {
        $arrShipping = SC_Helper_AmazonPay::buyerToArrayOfShipping([
            'shippingAddress' => self::address([
                'postalCode' => '1530064',
                'addressLine2' => '目黒セントラルスクエア',
                'addressLine3' => '201号室',
                'phoneNumber' => '03-1234-5678',
            ]),
        ]);

        $this->assertSame([
            'shipping_name01' => '配送先 太郎',
            'shipping_name02' => '',
            'shipping_zip01' => '153',
            'shipping_zip02' => '0064',
            'shipping_pref' => 13,
            'shipping_addr01' => '目黒区下目黒1-8-1',
            'shipping_addr02' => '目黒セントラルスクエア',
            'shipping_company_name' => '201号室',
            'shipping_tel01' => '0312',
            'shipping_tel02' => '3456',
            'shipping_tel03' => '78',
        ], $arrShipping);
    }

    public function testBuyerToArrayOfShippingWithoutAddress(): void
    {
        $this->assertSame(['shipping_name01' => 'keep'], SC_Helper_AmazonPay::buyerToArrayOfShipping([], ['shipping_name01' => 'keep']));
        $this->assertSame([], SC_Helper_AmazonPay::buyerToArrayOfShipping(['shippingAddress' => null]));
    }

    public function testBuyerToArrayOfShippingWithLongPhoneNumber(): void
    {
        // 国番号付きで 12 桁を越える場合は, 越えた分を tel03 に足す
        $arrShipping = SC_Helper_AmazonPay::buyerToArrayOfShipping([
            'shippingAddress' => self::address(['phoneNumber' => '+819012345678']),
        ]);

        $this->assertSame(['+819', '0123', '45678'], [
            $arrShipping['shipping_tel01'],
            $arrShipping['shipping_tel02'],
            $arrShipping['shipping_tel03'],
        ]);
    }

    public function testBuyerToArrayOfOrderForGuest(): void
    {
        $arrOrder = SC_Helper_AmazonPay::buyerToArrayOfOrder([
            'buyer' => ['buyerId' => 'amzn1.account.TEST', 'name' => '購入者 太郎', 'email' => 'buyer@example.com'],
            'billingAddress' => self::address(['postalCode' => '1530064', 'stateOrRegion' => 'Tokyo-to']),
            'paymentPreferences' => [['paymentDescriptor' => 'Visa ****1111']],
        ], ['memo04' => 'checkout-session-id']);

        $this->assertSame('checkout-session-id', $arrOrder['memo04']);
        $this->assertSame('amzn1.account.TEST', $arrOrder['memo06']);
        $this->assertSame('Visa ****1111', $arrOrder['memo07']);
        $this->assertSame('購入者 太郎', $arrOrder['order_name01']);
        $this->assertSame('buyer@example.com', $arrOrder['order_email']);
        $this->assertSame(SC_Helper_AmazonPay::PAYMENT_ID, $arrOrder['payment_id']);
        $this->assertSame(['153', '0064'], [$arrOrder['order_zip01'], $arrOrder['order_zip02']]);
        $this->assertSame(13, $arrOrder['order_pref']);
        $this->assertSame('目黒区下目黒1-8-1', $arrOrder['order_addr01']);
        $this->assertSame(0, $arrOrder['customer_id']);
    }

    public function testBuyerToArrayOfOrderForLoggedInCustomer(): void
    {
        SC_Customer_Ex::$customerId = 123;

        $arrOrder = SC_Helper_AmazonPay::buyerToArrayOfOrder([
            'buyer' => ['buyerId' => 'amzn1.account.TEST', 'name' => '購入者 太郎', 'email' => 'buyer@example.com'],
            'paymentPreferences' => [['paymentDescriptor' => 'Visa ****1111']],
        ]);

        $this->assertSame(123, $arrOrder['customer_id']);
        $this->assertArrayNotHasKey('order_zip01', $arrOrder);
    }

    public function testGeneratePayloadByLogin(): void
    {
        $this->assertSame([
            'signInReturnUrl' => 'https://example.com/mypage/login.php',
            'storeId' => 'amzn1.application-oa2-client.test',
            'signInScopes' => ['name', 'email', 'billingAddress', 'shippingAddress', 'phoneNumber'],
        ], SC_Helper_AmazonPay::generatePayloadByLogin(HTTPS_URL.'mypage/login.php'));
    }

    public function testGeneratePayloadByCart(): void
    {
        $payload = SC_Helper_AmazonPay::generatePayloadByCart([1, 2]);

        $this->assertSame([1, 2], array_keys($payload));
        $this->assertSame(
            'https://example.com/shopping/amazonpay.php?mode=processCheckout&cartKey=2',
            $payload[2]['webCheckoutDetails']['checkoutReviewReturnUrl']
        );
        $this->assertSame('amzn1.application-oa2-client.test', $payload[2]['storeId']);
        $this->assertSame(['name', 'email', 'phoneNumber', 'billingAddress'], $payload[2]['scopes']);
    }
}
