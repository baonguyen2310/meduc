<?php
namespace App\Model\Table;

use Cake\ORM\Query;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;
use Cake\Validation\Validator;
use Cake\Core\Configure;
use Cake\Cache\Cache;
use Cake\Utility\Hash;

class SettingsTable extends AppTable
{
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('settings');
        $this->setPrimaryKey('id');

    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->integer('id')
            ->allowEmptyString('id', null, 'create');

        return $validator;
    }

    public function getSettingWebsite()
    {
        $cache_key = SETTING . '_all';
        $result = Cache::read($cache_key);

        if(is_null($result)){
            $settings = TableRegistry::get('Settings')->find()->toList();

            $result = [];
            if(!empty($settings)){
                foreach ($settings as $k => $setting) {
                    $group_setting = !empty($setting['group_setting']) ? trim($setting['group_setting']) : null;
                    $code = !empty($setting['code']) ? trim($setting['code']) : null;
                    if(empty($group_setting) || empty($code)) continue;

                    if(!isset($result[$group_setting])) $result[$group_setting] = [];
                    $result[$group_setting][$code] = !empty($setting['value']) ? $setting['value'] : null;
                }
            }
            Cache::write($cache_key, $result);
        }

        return $result;
    }

    public function getSettingAutoTranslate()
    {
        $settings = TableRegistry::get('Settings')->getSettingWebsite();
        $setting_language = !empty($settings['language']) ? $settings['language'] : null;
        $languages = TableRegistry::get('Languages')->getList();

        $result = false;
        if(!empty($setting_language['auto_translate']) && count($languages) > 1){
            $result = true;
        }
        return $result;
    }

    public function getSettingByGroup($group = null)
    {
        if(empty($group)) return [];

        $setting = TableRegistry::get('Settings')->find()->where(['group_setting' => $group])->toList();
        $setting = Hash::combine($setting, '{n}.code', '{n}.value');
        return $setting;
    }

    public function getValueCommissionDiscountForPartner($customer_id = null, $exist_coupon = null)
    {
        $result = 0;
        if(empty($customer_id)) return $result;

        $customers_info = TableRegistry::get('Customers')->find()->where([
            'is_partner_affiliate' => 1,
            'status' => 1,
            'deleted' => 0,
            'id' => $customer_id
        ])->select(['id', 'level_partner_affiliate'])->first();
        if(empty($customers_info)) return $result;


        $settings = $this->getSettingWebsite();
        $affiliate_setting = !empty($settings['affiliate']) ? $settings['affiliate'] : [];

        $commissions = !empty($affiliate_setting['commissions']) ? json_decode($affiliate_setting['commissions'], true) : [];
        $commissions = Hash::combine($commissions, '{n}.key', '{n}');
        $level_partner_affiliate = !empty($customers_info['level_partner_affiliate']) ? intval($customers_info['level_partner_affiliate']) : 0;

        if(empty($commissions[$level_partner_affiliate])) return $result;

        $result = !empty($commissions[$level_partner_affiliate]['profit']) ? floatval($commissions[$level_partner_affiliate]['profit'])  : 0;
        if($exist_coupon && !empty($commissions[$level_partner_affiliate]['status_discount_sale'])) {
            $result = !empty($commissions[$level_partner_affiliate]['profit_sale']) ? floatval($commissions[$level_partner_affiliate]['profit_sale']) : 0;
        }

        return $result;
    }

    public function getValueCommissionDiscountForCustomer($exist_coupon = null){
        $result = 0;
        
        $settings = $this->getSettingWebsite();
        $affiliate_setting = !empty($settings['affiliate']) ? $settings['affiliate'] : [];

        $result = !empty($affiliate_setting['value_discount']) ? $affiliate_setting['value_discount'] : 0;

        if($exist_coupon && !empty($affiliate_setting['status_discount_sale'])) {
            $result = !empty($affiliate_setting['value_discount_sale']) ? $affiliate_setting['value_discount_sale'] : 0;
        }

        return $result;
    }

    public static function footerSocialUrl(string $network, string $value): ?string
    {
        $prefixes = [
            'facebook' => 'https://www.facebook.com/',
            'zalo' => 'https://zalo.me/',
            'youtube' => 'https://www.youtube.com/',
            'tiktok' => 'https://www.tiktok.com/',
        ];

        $value = trim($value);
        if ($value === '' || !isset($prefixes[$network])) {
            return null;
        }

        if (preg_match('~^https?://~i', $value)) {
            return filter_var($value, FILTER_VALIDATE_URL) ? $value : null;
        }

        if (!preg_match('~^[a-z0-9@][a-z0-9@_./?&=%#+-]*$~iD', $value)) {
            return null;
        }

        if (in_array($network, ['youtube', 'tiktok'], true)
            && $value[0] !== '@' && strpos($value, '/') === false) {
            $value = '@' . $value;
        }

        return $prefixes[$network] . $value;
    }

    public function formatDataWebsiteInfoByLang($data = [])
    {
        $languages = TableRegistry::get('Languages')->getList();  
        if(empty($data) || empty($languages)) return [];
        
        $result = [];
        foreach ($languages as $lang => $val) {
            if (empty($lang)) continue;

            $result[$lang] = [
                'company_logo' => !empty($data['company_logo']) ? $data['company_logo'] : null,
                'favicon' => !empty($data['favicon']) ? $data['favicon'] : null,
                'address' => !empty($data[$lang . '_address']) ? $data[$lang . '_address'] : null,
                'website_name' => !empty($data[$lang . '_website_name']) ? $data[$lang . '_website_name'] : null,
                'company_name' => !empty($data[$lang . '_company_name']) ? $data[$lang . '_company_name'] : null,
                'legal_name' => $data[$lang . '_legal_name'] ?? null,
                'tax_code' => $data[$lang . '_tax_code'] ?? null,
                'license_number' => $data[$lang . '_license_number'] ?? null,
                'operating_since' => $data[$lang . '_operating_since'] ?? null,
                'copyright' => !empty($data[$lang . '_copyright']) ? $data[$lang . '_copyright'] : null,
                'email' => !empty($data[$lang . '_email']) ? $data[$lang . '_email'] : null,
                'hotline' => !empty($data[$lang . '_hotline']) ? $data[$lang . '_hotline'] : null,
                'phone' => !empty($data[$lang . '_phone']) ? $data[$lang . '_phone'] : null,
                'map' => !empty($data[$lang . '_map']) ? $data[$lang . '_map'] : null,
                'zalo' => !empty($data[$lang . '_zalo']) ? $data[$lang . '_zalo'] : null,
                'facebook' => !empty($data[$lang . '_facebook']) ? $data[$lang . '_facebook'] : null,
                'tiktok' => !empty($data[$lang . '_tiktok']) ? $data[$lang . '_tiktok'] : null,
                'instagram' => !empty($data[$lang . '_instagram']) ? $data[$lang . '_instagram'] : null,
                'twitter' => !empty($data[$lang . '_twitter']) ? $data[$lang . '_twitter'] : null,
                'linkedin' => !empty($data[$lang . '_linkedin']) ? $data[$lang . '_linkedin'] : null,
                'whatsapp' => !empty($data[$lang . '_whatsapp']) ? $data[$lang . '_whatsapp'] : null,
                'youtube' => !empty($data[$lang . '_youtube']) ? $data[$lang . '_youtube'] : null,
                'shopee' => !empty($data[$lang . '_shopee']) ? $data[$lang . '_shopee'] : null,
                'lazada' => !empty($data[$lang . '_lazada']) ? $data[$lang . '_lazada'] : null,
                'tiki' => !empty($data[$lang . '_tiki']) ? $data[$lang . '_tiki'] : null,
                'sendo' => !empty($data[$lang . '_sendo']) ? $data[$lang . '_sendo'] : null,
                'sub_branch' => !empty($data[$lang . '_sub_branch']) ? $data[$lang . '_sub_branch'] : null,
                'affiliate_percent' => !empty($data[$lang . '_affiliate_percent']) ? $data[$lang . '_affiliate_percent'] : null,
            ];
            $result[$lang]['footer_social'] = [];
            foreach (['facebook', 'zalo', 'youtube', 'tiktok'] as $network) {
                $url = self::footerSocialUrl($network, $result[$lang][$network] ?? '');
                if ($url !== null) {
                    $result[$lang]['footer_social'][$network] = $url;
                }
            }
        }

        return $result;
    }
}
