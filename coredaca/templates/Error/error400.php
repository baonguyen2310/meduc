<?php
/**
 * @var \App\View\AppView $this
 */
use Cake\Core\Configure;
use Cake\Error\Debugger;

$this->layout = 'error';

if (Configure::read('debug')) :
    $this->layout = 'dev_error';

    $this->assign('title', $message);
    $this->assign('templateName', 'error400.php');

    $this->start('file');
?>
<?php if (!empty($error->queryString)) : ?>
    <p class="notice">
        <strong>SQL Query: </strong>
        <?= h($error->queryString) ?>
    </p>
<?php endif; ?>
<?php if (!empty($error->params)) : ?>
        <strong>SQL Query Params: </strong>
        <?php Debugger::dump($error->params) ?>
<?php endif; ?>
<?= $this->element('auto_table_warning') ?>
<?php

$this->end();
endif;
?>
<?php if ($error instanceof \Cake\Http\Exception\InvalidCsrfTokenException): ?>
    <h1>Phiên bảo mật đã thay đổi</h1>
    <p>Bạn tải lại trang rồi thực hiện lại thao tác nhé.</p>
<?php elseif ((int)$code === 404): ?>
    <h1>Không tìm thấy trang</h1>
    <p>Bạn kiểm tra lại đường dẫn hoặc quay về trang chủ.</p>
<?php else: ?>
    <h1><?= h($message) ?></h1>
<?php endif; ?>
