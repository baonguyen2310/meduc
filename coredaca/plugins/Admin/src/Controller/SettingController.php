<?php

namespace Admin\Controller;

use Admin\Controller\AppController;
use App\Model\Table\SettingsTable;
use Cake\Cache\Cache;
use Cake\ORM\TableRegistry;
use Cake\Core\Configure;
use Cake\Utility\Hash;
use Cake\Http\Response;
use Cake\ORM\Query;
use Cake\Core\Exception\Exception;
use Cake\Filesystem\File;
use Cake\Filesystem\Folder;
use Cake\Datasource\ConnectionManager;

class SettingController extends AppController {

    public function initialize(): void
    {
        parent::initialize();

        $this->loadComponent('Admin.UploadFile');
    }

    public function dashboard() 
    {
        $user = $this->Auth->user();
        $supper_admin = false;
        if(!empty($user['supper_admin'])){
            $supper_admin = true;
        }

        $this->js_page = [
            '/assets/js/pages/clear_cache.js'
        ];

        $this->set('title_for_layout', __d('admin', 'cau_hinh'));
        $this->set('path_menu', 'setting');
        $this->set('supper_admin', $supper_admin);
        $this->render('dashboard');
    }

    public function save($group = null)
    {
        $this->layout = false;
        $this->autoRender = false;

        $data = !empty($this->request->getData()) ? $this->request->getData() : [];

        if (!$this->getRequest()->is('post') || empty($group) || empty($data)) {
            $this->responseJson([MESSAGE => __d('admin', 'du_lieu_khong_hop_le')]);
        }

        $table = TableRegistry::get('Settings');

        $settings = $table->find()->where([
            'group_setting' => $group
        ])->toList();

        $settings_format = Hash::combine($settings, '{n}.code', '{n}.id');
        
        switch($group){
            case 'website_info':
                foreach ($data['sub_branch'] ?? [] as $lang => $sub_branch) {
                    $tmp_branch = [];
                    foreach ($sub_branch as $value) {
                        if(!empty($value['sub_name']) || !empty($value['sub_phone']) || !empty($value['sub_email']) || !empty($value['sub_address'])) {
                            array_push($tmp_branch, $value);
                        }
                    }

                    $data[$lang . '_sub_branch'] = !empty($tmp_branch) ? json_encode($tmp_branch) : null;
                }

                unset($data['sub_branch']);

                foreach (array_keys(TableRegistry::get('Languages')->getList()) as $lang) {
                    foreach (['legal_name', 'address', 'tax_code', 'license_number', 'operating_since', 'tiktok', 'youtube'] as $field) {
                        $key = $lang . '_' . $field;
                        if (!isset($data[$key])) {
                            continue;
                        }
                        if (!is_string($data[$key])) {
                            $this->responseJson([MESSAGE => __d('admin', 'du_lieu_khong_hop_le')]);
                        }

                        $data[$key] = trim($data[$key]);
                        if ($data[$key] === '') {
                            continue;
                        }
                        if ($field === 'operating_since' && !preg_match('/^[1-9][0-9]{3}$/D', $data[$key])) {
                            $this->responseJson([MESSAGE => 'Năm bắt đầu hoạt động cần có 4 chữ số.']);
                        }
                        if (in_array($field, ['tiktok', 'youtube'], true)
                            && SettingsTable::footerSocialUrl($field, $data[$key]) === null) {
                            $network = $field === 'tiktok' ? 'TikTok' : 'YouTube';
                            $this->responseJson([MESSAGE => "Vui lòng kiểm tra đường dẫn hoặc tên kênh {$network}."]);
                        }
                    }
                }
            break;

            case 'seo_info':
                $list_keyword = !empty($data['seo_keyword']) ? array_column(json_decode($data['seo_keyword'], true), 'value') : null;
                $data['seo_keyword'] = !empty($list_keyword) ? implode(', ', $list_keyword) : null;
            break;

            case 'email':
                $data['admin_receive_notification'] = !empty($data['admin_receive_notification']) ? 1 : 0;
            break;

             case 'approved_article':
             case 'approved_quiz':
             case 'approved_product':
                $data['role_id'] = !empty($data['role_id']) ? implode('|', $data['role_id']) : null;
            break;

            case 'point':
                $type_discount = !empty($data['type_discount']) ? $data['type_discount'] : null;
                $order_discount = isset($data['order_discount']) ? $data['order_discount'] : null;

                if (!empty($type_discount) && $type_discount == 1 && isset($order_discount) && $order_discount != '' && $order_discount <= 0) {
                    $this->responseJson([MESSAGE => __d('admin', 'chiet_khau_%_don_hang_phai_lon_hon_1_%')]);
                }

                if (!empty($type_discount) && $type_discount == 1 && isset($order_discount) && $order_discount != '' && $order_discount > 99) {
                    $this->responseJson([MESSAGE => __d('admin', 'chiet_khau_%_don_hang_phai_nho_hon_99_%')]);
                }

                $data['point_to_money'] = !empty($data['point_to_money']) ? str_replace(',', '', $data['point_to_money']) : null;
                $data['condition_refund_order'] = !empty($data['condition_refund_order']) ? str_replace(',', '', $data['condition_refund_order']) : null;
            break;

            case 'attendance':
                $list_keyword = !empty($data['seo_keyword']) ? array_column(json_decode($data['seo_keyword'], true), 'value') : null;
                $data['point_config'] = !empty($data['point_config']) ? implode(',',$data['point_config']) : null;
            break;

            case 'sms_brandname':
                $data['default_partner'] = !empty($data['default_partner']) ? $data['default_partner'] : null;
            break;

            case 'affiliate':
                $commissions = [];

                if (!empty($data['commissions'])) {
                    foreach ($data['commissions'] as $key => $item) {
                        array_push($commissions, [
                            'name' => !empty($item['name']) ? $item['name'] : null,
                            'key' => !empty($item['key']) ? intval($item['key']) : 0,
                            'image' => !empty($item['image']) ? $item['image'] : null,
                            'source' => !empty($item['source']) ? $item['source'] : null,
                            'number_referral' => !empty($item['number_referral']) ? intval(str_replace(',', '', $item['number_referral'])) : null,
                            'total_order' => !empty($item['total_order']) ? floatval(str_replace(',', '', $item['total_order'])) : null,
                            'profit' => !empty($item['profit']) ? $item['profit'] : null,
                            'status_discount_sale' => !empty($item['status_discount_sale']) ? intval($item['status_discount_sale']) : 0,
                            'profit_sale' => !empty($item['profit_sale']) ? $item['profit_sale'] : null,
                            'description' => !empty($item['description']) ? $item['description'] : null,
                        ]);
                    }

                    $data['commissions'] = json_encode($commissions);
                }
            break;

            case 'attributes_category':
                $category_id = !empty($data['category_id']) ? intval($data['category_id']) : null;
                $attributes = !empty($data['attributes']) ? implode(',', $data['attributes']) : null;

                // trường hợp nếu cập nhật trạng thái thì pass qua | nếu cập nhật cấu hình mà chưa chọn danh mục áp dụng thì thông báo lỗi
                if (empty($category_id) && !isset($data['status'])) {
                    $this->responseJson([MESSAGE => __d('admin', 'vui_long_chon_danh_muc_ap_dung')]);
                }

                // lấy dữ liệu cấu hình thuộc tính áp dụng theo danh mục
                $settings = TableRegistry::get('Settings')->getSettingWebsite();
                $setting_attributes_category = !empty($settings['attributes_category']) ? $settings['attributes_category'] : [];
                $apply_attributes = !empty($setting_attributes_category['apply_attributes']) ? json_decode($setting_attributes_category['apply_attributes'], true) : [];

                $apply_attributes[$category_id] = $attributes;
                if (empty($attributes)) {
                    unset($apply_attributes[$category_id]);
                }

                if (!empty($category_id) && !isset($data['status'])) {
                    $data['apply_attributes'] = json_encode($apply_attributes);
                }

                unset($data['category_id']);
                unset($data['attributes']);

            break;

            case 'brands_category':
                $category_id = !empty($data['category_id']) ? intval($data['category_id']) : null;
                $brands = !empty($data['brands']) ? implode(',', $data['brands']) : null;

                // trường hợp nếu cập nhật trạng thái thì pass qua | nếu cập nhật cấu hình mà chưa chọn danh mục áp dụng thì thông báo lỗi
                if (empty($category_id) && !isset($data['status'])) {
                    $this->responseJson([MESSAGE => __d('admin', 'vui_long_chon_danh_muc_ap_dung')]);
                }

                // lấy dữ liệu cấu hình thương hiệu áp dụng theo danh mục
                $settings = TableRegistry::get('Settings')->getSettingWebsite();
                $setting_brands_category = !empty($settings['brands_category']) ? $settings['brands_category'] : [];
                $apply_brands = !empty($setting_brands_category['apply_brands']) ? json_decode($setting_brands_category['apply_brands'], true) : [];

                $apply_brands[$category_id] = $brands;
                if (empty($brands)) {
                    unset($apply_brands[$category_id]);
                }

                if (!empty($category_id) && !isset($data['status'])) {
                    $data['apply_brands'] = json_encode($apply_brands);
                }

                unset($data['category_id']);
                unset($data['brands']);

            break;

            case 'send_message':
                if (!empty($data['slack'])) {
                    $data['slack'] = json_encode($data['slack']);
                }

                if (!empty($data['telegram'])) {
                    $data['telegram'] = json_encode($data['telegram']);
                }

                if (!empty($data['apply'])) {
                    $data['apply'] = json_encode($data['apply']);
                }
            break;
        }

        $data_save = [];    
        if(!empty($data)){
            foreach ($data as $code => $value) {
                $data_save[] = [
                    'id' => !empty($settings_format[$code]) ? intval($settings_format[$code]) : null,
                    'group_setting' => $group,
                    'code' => $code,
                    'value' => $value
                ];
            }
        }

        $data_save = $table->patchEntities($settings, $data_save);
        try{
            // save data
            if ($table->saveMany($data_save) === false) {
                $this->responseJson([MESSAGE => __d('admin', 'cap_nhat_khong_thanh_cong')]);
            }
            if ($group === 'website_info') {
                Cache::delete(SETTING . '_all');
            }

            $this->responseJson([CODE => SUCCESS]);
        }catch (Exception $e) {
            $this->responseJson([MESSAGE => $e->getMessage()]);
        }
    }

    public function websiteInfo()
    {
        $group = 'website_info';
        $setting_info = TableRegistry::get('Settings')->getSettingByGroup($group);
        $setting_info = TableRegistry::get('Settings')->formatDataWebsiteInfoByLang($setting_info);

        $sub_branch = [];
        if (!empty($setting_info)) {
            foreach ($setting_info as $lang => $setting) {
                if (!empty($setting['sub_branch'])) {
                    $sub_branch[$lang] = json_decode($setting['sub_branch'], true);
                }
            }
        }

        $languages = TableRegistry::get('Languages')->getList();
        $lang = $this->lang;      

        $this->set('group', $group);
        $this->set('website_info', $setting_info);
        $this->set('sub_branch', $sub_branch);
        $this->set('lang', $this->lang);
        $this->set('languages', $languages);
        $this->set('title_for_layout', __d('admin', 'thong_tin_website'));

        $this->js_page = [
            '/assets/js/pages/setting_website_info.js'
        ];

        $this->set('path_menu', 'setting');
        $this->render('website_info');
    }

    public function link()
    {
        $group = 'link';
        $link = TableRegistry::get('Settings')->getSettingByGroup($group);

        $this->set('group', $group);
        $this->set('link', $link);

        $this->set('path_menu', 'setting');
        $this->js_page = [
            '/assets/js/pages/setting_link.js'
        ];

        $this->set('title_for_layout', __d('admin', 'duong_dan_tinh'));
        $this->render('link');
    }

    public function embedCode()
    {
        $group = 'embed_code';
        $setting_info = TableRegistry::get('Settings')->getSettingByGroup($group);

        $this->set('path_menu', 'template');
        $this->set('group', $group);
        $this->set('embed_code', $setting_info);

        $this->js_page = [
            '/assets/plugins/global/ace/ace.js',
            '/assets/plugins/global/ace/theme-monokai.js',
            '/assets/plugins/global/ace/mode-html.js',
            '/assets/js/pages/setting_embed_code.js'
        ];

        $this->set('title_for_layout', __d('admin', 'ma_nhung'));
        $this->render('embed_code');
    }

    public function clearCache()
    {
        $this->layout = false;
        $this->autoRender = false;

        if (!$this->getRequest()->is('post')) {
            $this->responseJson([MESSAGE => __d('admin', 'phuong_thuc_khong_hop_le')]);
        }

        TableRegistry::get('App')->deleteAllCache();
        
        $this->responseJson([
            CODE => SUCCESS,
            MESSAGE => __d('admin', 'xoa_cache_thanh_cong')
        ]);        
    }

    public function clearData() 
    {
        // chỉ cho phép tài khoản root vào chức năng này
        $user = $this->Auth->user();
        if(empty($user['supper_admin'])){
            $this->showErrorPage('denied');
        }

        $this->js_page = [
            '/assets/js/pages/clear_data.js'
        ];
        $this->set('title_for_layout', __d('admin', 'xoa_du_lieu'));
        $this->render('clear_data');
    }

    public function processClearData()
    {
        $this->layout = false;
        $this->autoRender = false;

        if (!$this->getRequest()->is('post')) {
            $this->responseJson([MESSAGE => __d('admin', 'phuong_thuc_khong_hop_le')]);
        }

        $data = !empty($this->request->getData()) ? $this->request->getData() : [];
        
        if (empty($data)) {
            $this->responseJson([MESSAGE => __d('admin', 'chua_chon_muc_xoa_du_lieu')]);
        }

        $conn = ConnectionManager::get('default');
        try{
            $conn->begin();

            if(!empty($data['category_product'])){
                $query_category_product = 
                '
                    SET FOREIGN_KEY_CHECKS = 0;
                    DELETE FROM links WHERE type = "'. CATEGORY_PRODUCT .'";
                    TRUNCATE TABLE categories_product;
                    DELETE FROM categories_content WHERE category_id IN (
                        SELECT id FROM categories WHERE type = "'. PRODUCT .'"
                    );
                    DELETE FROM categories WHERE type = "'. PRODUCT .'";
                    SET FOREIGN_KEY_CHECKS = 1;
                ';
                $conn->execute($query_category_product);
            }

            if(!empty($data['category_article'])){
                $query_category_article = 
                ' 
                    SET FOREIGN_KEY_CHECKS = 0;
                    DELETE FROM links WHERE type = "'. CATEGORY_ARTICLE .'";
                    TRUNCATE TABLE categories_article;
                    DELETE FROM categories_content WHERE category_id IN (
                        SELECT id FROM categories WHERE type = "'. ARTICLE .'"
                    );
                    DELETE FROM categories WHERE type = "'. ARTICLE .'";
                    SET FOREIGN_KEY_CHECKS = 1;
                ';
                $conn->execute($query_category_article);
            }

            if(!empty($data['category_quiz'])){
                $query_category_quiz = 
                ' 
                    SET FOREIGN_KEY_CHECKS = 0;
                    DELETE FROM links WHERE type = "'. CATEGORY_QUIZ .'";
                    TRUNCATE TABLE categories_quiz;
                    DELETE FROM categories_content WHERE category_id IN (
                        SELECT id FROM categories WHERE type = "'. QUIZ .'"
                    );
                    DELETE FROM categories WHERE type = "'. QUIZ .'";
                    SET FOREIGN_KEY_CHECKS = 1;
                ';
                $conn->execute($query_category_quiz);
            }

            if(!empty($data['article'])){
                $query_article = 
                '
                    SET FOREIGN_KEY_CHECKS = 0;
                    DELETE from links where type = "'. ARTICLE_DETAIL .'";
                    TRUNCATE TABLE articles_content;
                    TRUNCATE TABLE categories_article;
                    TRUNCATE TABLE articles_attribute;
                    TRUNCATE TABLE articles;
                    DELETE from tags_relation where type = "'. ARTICLE_DETAIL .'";
                    SET FOREIGN_KEY_CHECKS = 1;
                ';
                $conn->execute($query_article);
            }

            if(!empty($data['quiz'])){
                $query_quiz = 
                '
                    SET FOREIGN_KEY_CHECKS = 0;
                    DELETE from links where type = "'. QUIZ_DETAIL .'";
                    TRUNCATE TABLE quizs_content;
                    TRUNCATE TABLE categories_quiz;
                    TRUNCATE TABLE quizs_attribute;
                    TRUNCATE TABLE quizs;
                    DELETE from tags_relation where type = "'. QUIZ_DETAIL .'";
                    SET FOREIGN_KEY_CHECKS = 1;
                ';
                $conn->execute($query_quiz);
            }

            if(!empty($data['tag'])){
                $query_tag = 
                '
                    SET FOREIGN_KEY_CHECKS = 0;
                    TRUNCATE TABLE tags;
                    TRUNCATE TABLE tags_relation;
                    SET FOREIGN_KEY_CHECKS = 1;
                ';
                $conn->execute($query_tag);
            }

            if(!empty($data['brand'])){
                $query_brand = 
                '
                    SET FOREIGN_KEY_CHECKS = 0;
                    DELETE from links where type = "'. BRAND_DETAIL .'";
                    TRUNCATE TABLE brands;
                    TRUNCATE TABLE brands_content;
                    SET FOREIGN_KEY_CHECKS = 1;
                ';
                $conn->execute($query_brand);
            }

            if(!empty($data['product'])){
                $query_product = 
                '
                    SET FOREIGN_KEY_CHECKS = 0;
                    DELETE from links where type = "'. PRODUCT_DETAIL .'";
                    TRUNCATE TABLE products_content;
                    TRUNCATE TABLE categories_product;
                    TRUNCATE TABLE products_attribute;
                    TRUNCATE TABLE products_item;
                    TRUNCATE TABLE products_item_attribute;
                    TRUNCATE TABLE products_attribute;
                    TRUNCATE TABLE products;
                    TRUNCATE TABLE wishlists;
                    DELETE from tags_relation where type = "'. PRODUCT_DETAIL .'";
                    SET FOREIGN_KEY_CHECKS = 1;
                ';
                $conn->execute($query_product);
            }

            if(!empty($data['customer'])){
                $query_customer = 
                ' 
                    SET FOREIGN_KEY_CHECKS = 0;
                    TRUNCATE TABLE customers;
                    TRUNCATE TABLE customers_account;
                    TRUNCATE TABLE customers_address;
                    TRUNCATE TABLE customers_bank;
                    TRUNCATE TABLE wishlists;
                    SET FOREIGN_KEY_CHECKS = 1;
                ';
                $conn->execute($query_customer);
            }

            if(!empty($data['comment'])){
                $query_customer = 
                ' 
                    SET FOREIGN_KEY_CHECKS = 0;
                    TRUNCATE TABLE comments;
                    TRUNCATE TABLE comments_like;
                    SET FOREIGN_KEY_CHECKS = 1;
                ';
                $conn->execute($query_customer);
            }

            if(!empty($data['counter'])){
                $query_customer = 
                ' 
                    SET FOREIGN_KEY_CHECKS = 0;
                    TRUNCATE TABLE counters;
                    TRUNCATE TABLE log_access;
                    SET FOREIGN_KEY_CHECKS = 1;
                ';
                $conn->execute($query_customer);
            }

            if(!empty($data['order'])){
                $query_order = 
                ' 
                    SET FOREIGN_KEY_CHECKS = 0;
                    TRUNCATE TABLE payments;
                    TRUNCATE TABLE shippings;
                    TRUNCATE TABLE orders_contact;
                    TRUNCATE TABLE orders_item;
                    TRUNCATE TABLE orders;
                    SET FOREIGN_KEY_CHECKS = 1;
                ';
                $conn->execute($query_order);
            }

            if(!empty($data['attribute'])){
                $query_attribute = 
                ' 
                    SET FOREIGN_KEY_CHECKS = 0;
                    TRUNCATE TABLE attributes_options_content;
                    TRUNCATE TABLE attributes_options;
                    TRUNCATE TABLE attributes_content;
                    TRUNCATE TABLE attributes;

                    TRUNCATE TABLE categories_attribute;
                    TRUNCATE TABLE articles_attribute;
                    TRUNCATE TABLE quizs_attribute;
                    TRUNCATE TABLE products_attribute;

                    SET FOREIGN_KEY_CHECKS = 1;
                ';
                $conn->execute($query_attribute);
            }

            if(!empty($data['contact'])){
                $query_contact = 
                ' 
                    SET FOREIGN_KEY_CHECKS = 0;
                    TRUNCATE TABLE contacts;
                    SET FOREIGN_KEY_CHECKS = 1;
                ';
                $conn->execute($query_contact);
            }

            if(!empty($data['notification'])){
                $query_contact = 
                ' 
                    SET FOREIGN_KEY_CHECKS = 0;
                    TRUNCATE TABLE notifications;
                    TRUNCATE TABLE notifications_sent;
                    TRUNCATE TABLE notifications_subscribe;
                    SET FOREIGN_KEY_CHECKS = 1;
                ';
                $conn->execute($query_contact);
            }

            if(!empty($data['promotion'])){
                $query_contact = 
                ' 
                    SET FOREIGN_KEY_CHECKS = 0;
                    TRUNCATE TABLE promotions;
                    TRUNCATE TABLE promotions_coupon;
                    SET FOREIGN_KEY_CHECKS = 1;
                ';
                $conn->execute($query_contact);
            }

            if(!empty($data['point'])){
                $query_contact = 
                ' 
                    SET FOREIGN_KEY_CHECKS = 0;
                    TRUNCATE TABLE customers_point;
                    TRUNCATE TABLE customers_point_history;
                    TRUNCATE TABLE customers_point_tick;
                    TRUNCATE TABLE customers_point_tomoney;
                    SET FOREIGN_KEY_CHECKS = 1;
                ';
                $conn->execute($query_contact);
            }

            if(!empty($data['affiliate'])){
                $query_contact = 
                ' 
                    SET FOREIGN_KEY_CHECKS = 0;
                    TRUNCATE TABLE customers_affiliate;
                    TRUNCATE TABLE customers_affiliate_order;
                    TRUNCATE TABLE customers_affiliate_request;
                    SET FOREIGN_KEY_CHECKS = 1;
                ';
                $conn->execute($query_contact);
            }

            $this->responseJson([
                CODE => SUCCESS,
                MESSAGE => __d('admin', 'xoa_du_lieu_thanh_cong')
            ]);

            $conn->commit();
        }catch (Exception $e) {
            $conn->rollback();
            $this->responseJson([MESSAGE => $e->getMessage()]);  
        }  
    }

    public function changeMode()
    {
        $group = 'website_mode';
        $website_mode = TableRegistry::get('Settings')->find()->where([
            'group_setting' => $group
        ])->first();

        $this->set('group', $group);
        $this->set('website_mode', $website_mode);
        $this->set('title_for_layout', __d('admin', 'doi_che_do_website'));

        $this->js_page = [
            '/assets/js/pages/setting_change_mode.js'
        ];

        $this->set('path_menu', 'setting');
        $this->render('change_mode');
    }

    public function recaptcha()
    {
        $group = 'recaptcha';
        $recaptcha = TableRegistry::get('Settings')->getSettingByGroup($group);       

        $this->set('group', $group);
        $this->set('recaptcha', $recaptcha);

        $this->js_page = [
            '/assets/js/pages/setting_recaptcha.js'
        ];

        $this->set('title_for_layout', 'reCAPTCHA v3');
        $this->set('path_menu', 'setting');
        $this->render('recaptcha');
    }

    public function product()
    {
        $group = 'product';
        $product = TableRegistry::get('Settings')->getSettingByGroup($group);
     
        $this->set('group', $group);
        $this->set('product', $product);
        $this->set('title_for_layout', __d('admin', 'cau_hinh_san_pham'));

        $this->js_page = [
            '/assets/js/pages/setting_product.js'
        ];

        $this->set('path_menu', 'setting');
        $this->render('product');
    }

    public function affiliate()
    {
        $group = 'affiliate';
        $affiliate = TableRegistry::get('Settings')->getSettingByGroup($group);
        $commissions = !empty($affiliate['commissions']) ? json_decode($affiliate['commissions'], true) : [];
     
        $this->set('group', $group);
        $this->set('affiliate', $affiliate);
        $this->set('commissions', $commissions);
        $this->set('title_for_layout', __d('admin', 'cau_hinh_chuong_trinh_affiliate'));

        $this->js_page = [
            '/assets/plugins/custom/tinymce6/tinymce.min.js',
            '/assets/js/pages/setting_affiliate.js'
        ];

        $this->set('path_menu', 'setting');
        $this->render('affiliate');
    }

    public function order()
    {
        $group = 'order';
        $order = TableRegistry::get('Settings')->getSettingByGroup($group);

        $this->set('group', $group);
        $this->set('order', $order);
        $this->set('title_for_layout', __d('admin', 'cau_hinh_don_hang'));

        $this->js_page = [
            '/assets/js/pages/setting_product.js'
        ];

        $this->set('path_menu', 'setting');
        $this->render('order');
    }

    public function point()
    {
        $point = TableRegistry::get('Settings')->getSettingByGroup('point');
        $attendance = TableRegistry::get('Settings')->getSettingByGroup('attendance');
        
        $attendance['point_config'] = !empty($attendance['point_config']) ? explode(",", $attendance['point_config']) : [];

        $this->set('attendance', $attendance);
        $this->set('point', $point);
        $this->set('title_for_layout', __d('admin', 'cau_hinh_tich_diem'));

        $this->js_page = [
            '/assets/js/pages/setting_point.js'
        ];

        $this->set('path_menu', 'setting');
        $this->render('point');
    }

    public function social()
    {
        $group = 'social';
        $social = TableRegistry::get('Settings')->getSettingByGroup($group);
     
        $this->set('group', $group);
        $this->set('social', $social);
        $this->set('title_for_layout', __d('admin', 'cau_hinh_mang_xa_hoi'));

        $this->js_page = [
            '/assets/js/pages/setting_social.js'
        ];

        $this->set('path_menu', 'setting');
        $this->render('social');
    }

    public function customer()
    {
        $group = 'customer';
        $customer = TableRegistry::get('Settings')->getSettingByGroup($group);
     
        $this->set('group', $group);
        $this->set('customer', $customer);
        $this->set('title_for_layout', __d('admin', 'cau_hinh_khach_hang'));

        $this->js_page = [
            '/assets/js/pages/setting_customer.js'
        ];

        $this->set('path_menu', 'setting');
        $this->render('customer');
    }

    public function api()
    {
        $group = 'api';
        $api = TableRegistry::get('Settings')->getSettingByGroup($group);

        $this->set('group', $group);
        $this->set('api', $api);
        $this->set('title_for_layout', __d('admin', 'thiet_lap_thong_tin_api'));

        $this->js_page = [
            '/assets/js/pages/setting_api.js'
        ];

        $this->set('path_menu', 'setting');
        $this->render('api');
    }

    public function approved()
    {
        $approved_product = TableRegistry::get('Settings')->getSettingByGroup('approved_product');
        if(!empty($approved_product['role_id'])){
            $approved_product['role_id'] = explode('|', $approved_product['role_id']);
        }
        $approved_article = TableRegistry::get('Settings')->getSettingByGroup('approved_article');
        if(!empty($approved_article['role_id'])){
            $approved_article['role_id'] = explode('|', $approved_article['role_id']);
        }
        $approved_quiz = TableRegistry::get('Settings')->getSettingByGroup('approved_quiz');
        if(!empty($approved_quiz['role_id'])){
            $approved_quiz['role_id'] = explode('|', $approved_quiz['role_id']);
        }

        $roles = TableRegistry::get('Roles')->queryListRoles([FIELD => LIST_INFO])->toList();
        $roles = Hash::combine($roles, '{n}.id', '{n}.name');

        $this->set('approved_product', $approved_product);
        $this->set('approved_article', $approved_article);
        $this->set('approved_quiz', $approved_quiz);
        $this->set('roles', $roles);

        $this->set('title_for_layout', __d('admin', 'thiet_lap_quyen_duyet_bai_viet'));

        $this->js_page = [
            '/assets/js/pages/setting_approved.js'
        ];

        $this->set('path_menu', 'setting');
        $this->render('approved');
    }

    public function plugin()
    {
        // chỉ cho phép tài khoản root vào chức năng này
        // $user = $this->Auth->user();
        // if(empty($user['supper_admin'])){
        //     $this->showErrorPage('denied');
        // }
        
        $this->js_page = '/assets/js/pages/plugin.js';

        $this->set('path_menu', 'mobile_app');
        $this->set('title_for_layout', __d('admin', 'danh_sach_plugin'));
    }

    public function pluginJson()
    {
        if (!$this->getRequest()->is('post')) {
            $this->responseJson([MESSAGE => __d('admin', 'phuong_thuc_khong_hop_le')]);
        }

        $table = TableRegistry::get('Plugins');
        $utilities = $this->loadComponent('Utilities');

        $data = $params = $block = [];

        $limit = PAGINATION_LIMIT_ADMIN;
        $page = 1;
        $data = !empty($this->request->getData()) ? $this->request->getData() : [];

        // params query
        $params[QUERY] = !empty($data[QUERY]) ? $data[QUERY] : [];

        // params filter
        $params[FILTER] = !empty($data[DATA_FILTER]) ? $data[DATA_FILTER] : [];
        if(!empty($params[QUERY])){
            $params[FILTER] = array_merge($params[FILTER], $params[QUERY]);
        }

        // params         
        $params[SORT] = !empty($data[SORT]) ? $data[SORT] : [];

        // page and limit
        $page = !empty($data[PAGINATION][PAGE]) ? intval($data[PAGINATION][PAGE]) : 1;
        $limit = !empty($data[PAGINATION][PERPAGE]) ? intval($data[PAGINATION][PERPAGE]) : PAGINATION_LIMIT_ADMIN;


        // sort 
        $sort_field = !empty($params[SORT][FIELD]) ? $params[SORT][FIELD] : null;
        $sort_type = !empty($params[SORT][SORT]) ? $params[SORT][SORT] : null;

        try {
            $plugin = $this->paginate($table->queryListPlugin($params), [
                'limit' => $limit,
                'page' => $page,
                'order' => [
                    $sort_field => $sort_type
                ]
            ])->toArray();
        } catch (Exception $e) {
            $page = 1;
            $plugin = $this->paginate($table->queryListPlugin($params), [
                'limit' => $limit,
                'page' => $page,
                'order' => [
                    $sort_field => $sort_type
                ]
            ])->toArray();
        }

        $pagination_info = !empty($this->request->getAttribute('paging')['Plugins']) ? $this->request->getAttribute('paging')['Plugins'] : [];
        $meta_info = $utilities->formatPaginationInfo($pagination_info);

        $this->responseJson([
            CODE => SUCCESS,
            MESSAGE => __d('admin', 'xu_ly_du_lieu_thanh_cong'),
            DATA => $plugin, 
            META => $meta_info
        ]);
    }

    public function changeStatusPlugin()
    {
        $this->layout = false;
        $this->autoRender = false;

        $data = $this->getRequest()->getData();
        $ids = !empty($data['ids']) ? $data['ids'] : [];
        $status = !empty($data['status']) ? intval($data['status']) : 0;

        if (!$this->getRequest()->is('post')) {
            $this->responseJson([MESSAGE => __d('admin', 'phuong_thuc_khong_hop_le')]);
        }

        if (empty($ids) || !is_array($ids)) {
            $this->responseJson([MESSAGE => __d('admin', 'du_lieu_khong_hop_le')]);
        }

        $table = TableRegistry::get('Plugins');

        $plugins = $table->find()->where([
            'Plugins.id IN' => $ids
        ])->select(['Plugins.id', 'Plugins.status'])->toList();
        
        if(empty($plugins)){
            $this->responseJson([MESSAGE => __d('admin', 'khong_tim_thay_thong_tin_plugin')]);
        }

        $patch_data = [];
        foreach ($ids as $k => $plugins_id) {
            $patch_data[] = [
                'id' => $plugins_id,
                'status' => $status,
                'draft' => 0
            ];
        }
        
        $data_entities = $table->patchEntities($plugins, $patch_data);
        $conn = ConnectionManager::get('default');
        try{
            $conn->begin();

            $change_status = $table->saveMany($data_entities);            
            if (empty($change_status)){
                throw new Exception();
            }

            $conn->commit();
            $this->responseJson([CODE => SUCCESS, MESSAGE => __d('admin', 'cap_nhat_trang_thai_san_pham_thanh_cong')]);

        }catch (Exception $e) {
            $conn->rollback();
            $this->responseJson([MESSAGE => $e->getMessage()]);  
        }
    }

    public function smsBrandname()
    {
        $sms_brandname = TableRegistry::get('Settings')->getSettingByGroup('sms_brandname');

        $sms_brandname['fpt_telecom'] = !empty($sms_brandname['fpt_telecom']) ? json_decode($sms_brandname['fpt_telecom'], true) : [];
        $sms_brandname['esms'] = !empty($sms_brandname['esms']) ? json_decode($sms_brandname['esms'], true) : [];

        $this->js_page = [
            '/assets/js/pages/sms_brandname.js'
        ];

        $this->set('sms_brandname', $sms_brandname);
        $this->set('path_menu', 'setting');
        $this->set('title_for_layout', __d('admin', 'sms_brandname'));

    }
    
    public function saveFptTelecom()
    {
        $group = 'sms_brandname';
        $code = 'fpt_telecom';

        $data = !empty($this->request->getData()) ? $this->request->getData() : [];        
        if (!$this->getRequest()->is('post') || empty($data[$code])) {
            $this->responseJson([MESSAGE => __d('admin', 'du_lieu_khong_hop_le')]);
        }

        $table = TableRegistry::get('Settings');        

        $setting = $table->find()->where([
            'group_setting' => $group, 
            'code' => $code
        ])->first();

        $data_save = [
            'group_setting' => $group,
            'code' => $code,
            'value' => json_encode($data[$code])
        ];
        
        if(!empty($setting)){
            $entity = $table->patchEntity($setting, $data_save);
        }else{
            $entity = $table->newEntity($data_save);
        }

        try{
            $save = $table->save($entity);

            $this->responseJson([CODE => SUCCESS]);
        }catch (Exception $e) {
            $this->responseJson([MESSAGE => $e->getMessage()]);
        }
    }

    public function saveEsms()
    {
        $group = 'sms_brandname';
        $code = 'esms';

        $data = !empty($this->request->getData()) ? $this->request->getData() : [];        
        if (!$this->getRequest()->is('post') || empty($data[$code])) {
            $this->responseJson([MESSAGE => __d('admin', 'du_lieu_khong_hop_le')]);
        }

        $table = TableRegistry::get('Settings');        

        $setting = $table->find()->where([
            'group_setting' => $group, 
            'code' => $code
        ])->first();

        $data_save = [
            'group_setting' => $group,
            'code' => $code,
            'value' => json_encode($data[$code])
        ];
        
        if(!empty($setting)){
            $entity = $table->patchEntity($setting, $data_save);
        }else{
            $entity = $table->newEntity($data_save);
        }

        try{
            $save = $table->save($entity);

            $this->responseJson([CODE => SUCCESS]);
        }catch (Exception $e) {
            $this->responseJson([MESSAGE => $e->getMessage()]);
        }
    }

    public function notification()
    {
        $group = 'notification';
        $notification = TableRegistry::get('Settings')->getSettingByGroup($group);

        $this->js_page = [
            '/assets/js/pages/setting_notification.js'
        ];

        $this->set('group', $group);
        $this->set('notification', $notification);
        $this->set('path_menu', 'setting');
        $this->set('title_for_layout', __d('admin', 'gui_thong_bao'));

    }

    public function sendMessages()
    {
        $group = 'send_message';
        $send_message = TableRegistry::get('Settings')->getSettingByGroup($group);
        $slack = !empty($send_message['slack']) ? json_decode($send_message['slack'], true) : [];
        $telegram = !empty($send_message['telegram']) ? json_decode($send_message['telegram'], true) : [];
        $apply = !empty($send_message['apply']) ? json_decode($send_message['apply'], true) : [];

        $this->js_page = [
            '/assets/js/pages/send_message.js'
        ];

        $this->set('group', $group);
        $this->set('slack', $slack);
        $this->set('telegram', $telegram);
        $this->set('apply', $apply);
        $this->set('title_for_layout', __d('admin', 'thiet_lap_thong_tin_api'));
        $this->set('path_menu', 'setting');
    }

    public function cdnPath()
    {
        $table = TableRegistry::get('Settings');

        $group = 'profile';
        $profile = $table->find()->where([
            'group_setting' => $group
        ])->toList();

        $profile = Hash::combine($profile, '{n}.code', '{n}.value');

        $this->set('profile', $profile);
        $this->set('group', $group);

        $this->js_page = [
            '/assets/js/pages/setting_cdn.js'
        ];

        $this->set('title_for_layout', __d('admin', 'duong_dan_cdn'));
        $this->set('path_menu', 'setting');
    }

    public function language()
    {
        $table = TableRegistry::get('Settings');

        $group = 'language';
        $setting = $table->find()->where([
            'group_setting' => $group
        ])->toList();

        $setting = Hash::combine($setting, '{n}.code', '{n}.value');

        $this->set('setting', $setting);
        $this->set('group', $group);

        $this->js_page = [
            '/assets/js/pages/setting_language.js'
        ];

        $this->set('title_for_layout', __d('admin', 'ngon_ngu'));
        $this->set('path_menu', 'setting');
    }

    public function exportData()
    {
        // chỉ cho phép tài khoản root vào chức năng này
        $user = $this->Auth->user();
        if(empty($user['supper_admin'])){
            $this->showErrorPage('denied');
        }

        $migrate_info = $this->loadComponent('Admin.ExportData')->readMigrateDataExportInfo();
        $this->set('migrate', !empty($migrate_info['initialization']) ? $migrate_info['initialization'] : []);

        $this->js_page = [
            '/assets/js/pages/export_data.js'
        ];

        $this->set('title_for_layout', __d('admin', 'export_du_lieu_mau'));
        $this->render('export_data');
    }

    public function initializeExportData()
    {
        $this->autoRender = false;

        $result = $this->loadComponent('Admin.ExportData')->initializeExportData();
        $this->responseJson($result);  
    }

    public function readDatabase()
    {
        $this->autoRender = false;

        $result = $this->loadComponent('Admin.ExportData')->readDatabase();
        $this->responseJson($result);
    }

    public function loadListAttributesExport()
    {
        $this->viewBuilder()->enableAutoLayout(false);

        $data = $this->getRequest()->getData();
        $filter = !empty($data['data_filter']) ? $data['data_filter'] : null;
        $attribute_type = !empty($filter['attribute_type']) ? $filter['attribute_type'] : null;

        if (!$this->getRequest()->is('post') || empty($filter) || empty($attribute_type)) {
            $this->responseJson([MESSAGE => __d('admin', 'phuong_thuc_khong_hop_le')]);
        }

        // Danh sách thuộc tính mở rộng của sản phẩm
        $table = TableRegistry::get('Attributes');
        $attributes = $table->queryListAttributes([FILTER => $filter])->toList();

        $migrate_info = $this->loadComponent('Admin.ExportData')->readMigrateDataExportInfo();
        $migrate_attributes = !empty($migrate_info['attributes']) ? $migrate_info['attributes'] : [];
        $migrate_attributes = !empty($migrate_attributes['ids_' . $attribute_type]) ? json_decode($migrate_attributes['ids_' . $attribute_type], true) : [];

        $this->set('attributes', $attributes);
        $this->set('migrate_attributes', $migrate_attributes);
        $this->set('attribute_type', $attribute_type);
        $this->render('load_list_attributes_export');
    }

    public function configAttributes()
    {
        $this->autoRender = false;

        $data = $this->getRequest()->getData();
        if (!$this->getRequest()->is('post')) {
            $this->responseJson([MESSAGE => __d('admin', 'phuong_thuc_khong_hop_le')]);
        }

        $result = $this->loadComponent('Admin.ExportData')->configAttributes($data);
        $this->responseJson($result);
    }

    public function configDataExport()
    {
        $this->autoRender = false;

        $data = $this->getRequest()->getData();
        if (!$this->getRequest()->is('post')) {
            $this->responseJson([MESSAGE => __d('admin', 'phuong_thuc_khong_hop_le')]);
        }

        $result = $this->loadComponent('Admin.ExportData')->configDataExport($data);
        $this->responseJson($result);
    }

    public function importData()
    {
        // chỉ cho phép tài khoản root vào chức năng này
        $user = $this->Auth->user();
        if(empty($user['supper_admin'])){
            $this->showErrorPage('denied');
        }
        
        $this->set('title_for_layout', __d('admin', 'import_du_lieu_mau'));
        $this->render('import_data');
    }
}
