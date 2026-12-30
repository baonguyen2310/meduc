<?php
declare(strict_types=1);

/**
 * CakePHP(tm) : Rapid Development Framework (https://cakephp.org)
 * Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 *
 * Licensed under The MIT License
 * For full copyright and license information, please see the LICENSE.txt
 * Redistributions of files must retain the above copyright notice.
 *
 * @copyright     Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 * @link          https://cakephp.org CakePHP(tm) Project
 * @since         3.3.4
 * @license       https://opensource.org/licenses/mit-license.php MIT License
 */
namespace App\Controller;

use Cake\Controller\Controller;
use Cake\Core\Configure;
use Cake\Event\EventInterface;

/**
 * Error Handling Controller
 *
 * Render errors without loading the normal storefront or its database dependencies.
 */
class ErrorController extends Controller
{
    /**
     * Initialization hook method.
     *
     * @return void
     */
    public function initialize(): void
    {
        $this->loadComponent('RequestHandler');
    }

    /**
     * beforeRender callback.
     *
     * @param \Cake\Event\EventInterface $event Event.
     * @return \Cake\Http\Response|null|void
     */
    public function beforeRender(EventInterface $event)
    {
        // chuyển về trang 404 khi lỗi không tồn tại url ở admin (chỉ hoạt động trên bản live)
        if($this->request->clientIp() != '127.0.0.1' && strpos($this->request->getPath(), ADMIN_PATH) === 0){
            return $this->redirect(ADMIN_PATH . '/404');
        }

        Configure::write('App.paths.templates', [ROOT . DS . 'templates' . DS]);
        $this->viewBuilder()->setTemplatePath('Error');
    }
}
