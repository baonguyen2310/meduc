<div class="kt-subheader kt-grid__item">
    <div class="kt-container kt-container--fluid">
        <h3 class="kt-subheader__title">Danh mục môn</h3>
        {if $installed}<a href="{ADMIN_PATH}/subjects/add" class="btn btn-brand">Thêm môn</a>{/if}
    </div>
</div>
<div class="kt-container kt-container--fluid">
    <div class="kt-portlet">
        <div class="kt-portlet__body">
            {if !$installed}
                <p class="mb-0">Danh mục môn chưa được cài đặt.</p>
            {else}
                <div class="table-responsive">
                    <table class="table table-striped">
                        <thead>
                            <tr><th scope="col" class="text-center">STT</th><th>Tên môn</th><th>Mã môn</th><th>Sản phẩm</th><th>Tài liệu</th><th>Môn bổ trợ</th></tr>
                        </thead>
                        <tbody>
                            {foreach $subjects as $subject}
                                <tr>
                                    <td class="text-center">{$subject@iteration}</td>
                                    <th scope="row"><a href="{ADMIN_PATH}/subjects/edit/{$subject.id}">{$subject.name|escape}</a></th>
                                    <td>{$subject.code|escape}</td>
                                    <td>{$subject.product_count}</td><td>{$subject.article_count}</td><td>{$subject.related_count}</td>
                                </tr>
                            {foreachelse}
                                <tr><td colspan="6">Chưa có môn nào.</td></tr>
                            {/foreach}
                        </tbody>
                    </table>
                </div>
            {/if}
        </div>
    </div>
</div>
