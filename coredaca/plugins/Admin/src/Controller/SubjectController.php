<?php
declare(strict_types=1);

namespace Admin\Controller;

use App\Service\RelatedLearning;
use App\Service\SubjectCatalog;
use Cake\Event\EventInterface;
use Cake\Http\Exception\ForbiddenException;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Exception\ServiceUnavailableException;
use InvalidArgumentException;

class SubjectController extends AppController
{
    public function beforeFilter(EventInterface $event)
    {
        parent::beforeFilter($event);
        if ($this->Auth->user('id') && (!defined('MEDUC_FA_ADMIN') || !MEDUC_FA_ADMIN)) {
            throw new ForbiddenException('Chỉ quản trị viên được quản lý danh mục môn.');
        }
    }

    public function index()
    {
        $this->request->allowMethod(['get']);
        $installed = SubjectCatalog::installed();
        $subjects = $installed ? SubjectCatalog::all() : [];
        $this->set(compact('installed', 'subjects'));
        $this->set('path_menu', 'subjects');
        $this->set('title_for_layout', 'Danh mục môn');
    }

    public function edit($id = null)
    {
        $this->request->allowMethod(['get', 'post']);
        if (!SubjectCatalog::installed()) {
            throw new ServiceUnavailableException('Danh mục môn chưa được cài đặt.');
        }

        $id = (int)$id;
        $subject = $id ? SubjectCatalog::find($id) : ['name' => '', 'code' => ''];
        if (!$subject) {
            throw new NotFoundException('Không tìm thấy môn.');
        }
        $selected = SubjectCatalog::assignments($id);
        $has_recommendations = RelatedLearning::preferencesAvailable();
        $preferred = $has_recommendations ? RelatedLearning::preferences($id) : [];
        $error = null;
        if ($this->request->is('post')) {
            $data = $this->request->getData();
            try {
                $id = SubjectCatalog::save($id, $data);
                return $this->redirect(ADMIN_PATH . '/subjects/edit/' . $id . '?saved=1');
            } catch (InvalidArgumentException $exception) {
                $error = $exception->getMessage();
                if (is_string($data['name'] ?? null)) {
                    $subject['name'] = $data['name'];
                }
                if (!$id && is_string($data['code'] ?? null)) {
                    $subject['code'] = $data['code'];
                }
                foreach ($selected as $field => $values) {
                    $posted = $data[$field] ?? [];
                    $selected[$field] = is_array($posted) ? array_map('intval', array_filter($posted, 'is_scalar')) : [];
                }
                if (!empty($data['edit_recommendations'])) {
                    foreach ($preferred as $kind => $values) {
                        $posted = $data['recommendations'][$kind] ?? [];
                        $preferred[$kind] = is_array($posted) ? array_map('intval', array_filter($posted, 'is_scalar')) : [];
                    }
                }
            }
        }

        $labels = [
            'knowledge' => 'Khóa ôn kiến thức',
            'exam_solution' => 'Khóa luyện thi',
            'quiz' => 'Đề thi',
            'book' => 'Sách',
            'blouse' => 'Áo blouse',
            'equipment' => 'Thiết bị y tế',
        ];
        $product_groups = [];
        foreach ($labels as $group => $label) {
            $product_groups[$group] = ['label' => $label, 'options' => []];
        }
        foreach (SubjectCatalog::products() as $product) {
            $product_groups[$product['group']]['options'][$product['id']] = $product['name'];
        }
        $documents = array_column(SubjectCatalog::documents(), 'name', 'id');
        $related = array_column(SubjectCatalog::all(), 'name', 'id');
        unset($related[$id]);
        $recommendation_groups = [];
        if ($has_recommendations) {
            $recommendation_groups = RelatedLearning::rowTypes();
            foreach ((new RelatedLearning('vi'))->catalogs() as $kind => $cards) {
                $options = array_column($cards, 'name', 'id');
                asort($options, SORT_NATURAL | SORT_FLAG_CASE);
                $recommendation_groups[$kind]['options'] = $options;
            }
        }
        $form_url = $id ? ADMIN_PATH . '/subjects/edit/' . $id : ADMIN_PATH . '/subjects/add';
        $saved = (bool)$this->request->getQuery('saved');
        $this->set(compact(
            'id', 'subject', 'selected', 'product_groups', 'documents', 'related', 'form_url', 'error', 'saved',
            'recommendation_groups', 'preferred'
        ));
        $this->set('path_menu', 'subjects');
        $this->set('title_for_layout', $id ? 'Sửa môn' : 'Thêm môn');
    }
}
