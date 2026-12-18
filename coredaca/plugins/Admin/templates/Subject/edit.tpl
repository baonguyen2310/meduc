<div class="kt-subheader kt-grid__item">
    <div class="kt-container kt-container--fluid">
        <h3 class="kt-subheader__title">{$title_for_layout|escape}</h3>
        <a href="{ADMIN_PATH}/subjects" class="btn btn-light">Danh sách môn</a>
    </div>
</div>
<div class="kt-container kt-container--fluid">
    {if $error}<div class="alert alert-danger" role="alert">{$error|escape}</div>{/if}
    {if $saved && !$error}<div class="alert alert-success" role="status">Đã lưu môn và các liên kết.</div>{/if}
    {$this->Form->create(null, ['url'=>$form_url, 'type'=>'post'])}
    <div class="kt-portlet">
        <div class="kt-portlet__body">
            <div class="row">
                <div class="col-md-6 form-group">
                    <label for="subject-name">Tên môn</label>
                    <input class="form-control" id="subject-name" name="name" value="{$subject.name|escape}" maxlength="180" required>
                </div>
                <div class="col-md-6 form-group">
                    <label for="subject-code">Mã môn</label>
                    {if $id}
                        <input class="form-control" id="subject-code" value="{$subject.code|escape}" readonly>
                    {else}
                        <input class="form-control" id="subject-code" name="code" value="{$subject.code|escape}" maxlength="120"
                            pattern="[a-z0-9]+(-[a-z0-9]+)*" placeholder="Tự tạo từ tên nếu để trống">
                    {/if}
                </div>
            </div>
            <div class="row subject-assignments">
                {foreach $product_groups as $type => $group}
                    {$input_id = "subject-products-{$type}"}
                    <div class="col-lg-6 form-group">
                        <label for="{$input_id|escape}">{$group.label|escape}</label>
                        {$this->Form->select('product_ids', $group.options, ['id'=>$input_id, 'multiple'=>true, 'hiddenField'=>false, 'default'=>$selected.product_ids, 'class'=>'form-control subject-select', 'data-placeholder'=>'Tìm và chọn'])}
                    </div>
                {/foreach}
                <div class="col-lg-6 form-group">
                    <label for="subject-documents">Tài liệu</label>
                    {$this->Form->select('article_ids', $documents, ['id'=>'subject-documents', 'multiple'=>true, 'hiddenField'=>false, 'default'=>$selected.article_ids, 'class'=>'form-control subject-select', 'data-placeholder'=>'Chọn tài liệu'])}
                </div>
                <div class="col-lg-6 form-group">
                    <label for="subject-related">Môn bổ trợ cho môn này</label>
                    {$this->Form->select('related_ids', $related, ['id'=>'subject-related', 'multiple'=>true, 'hiddenField'=>false, 'default'=>$selected.related_ids, 'class'=>'form-control subject-select', 'data-placeholder'=>'Chọn môn bổ trợ'])}
                    <small class="form-text text-muted">Các môn này bổ sung gợi ý trên trang chi tiết khi môn chính có ít nội dung.</small>
                </div>
            </div>
            {if !empty($recommendation_groups)}
                <hr>
                <fieldset class="subject-assignments">
                    <legend class="h5">Ưu tiên bán chéo</legend>
                    <p class="text-muted">Áp dụng cho trang chi tiết của các sản phẩm và tài liệu thuộc môn này. Khi có nội dung cùng môn, một thẻ cùng môn sẽ đứng đầu. Chọn tối đa 4 mục mỗi hàng hoặc để trống để hệ thống tự gợi ý.</p>
                    {$this->Form->hidden('edit_recommendations', ['value'=>1])}
                    <div class="row">
                        {foreach $recommendation_groups as $type => $group}
                            {$input_id = "subject-recommendations-{$type}"}
                            <div class="col-lg-4 form-group">
                                <label for="{$input_id|escape}">{$group.label|escape} liên quan</label>
                                {$this->Form->select("recommendations.{$type}", $group.options, ['id'=>$input_id, 'multiple'=>true, 'hiddenField'=>false, 'value'=>$preferred[$type], 'class'=>'form-control subject-select subject-recommendation-select', 'data-placeholder'=>'Tìm và chọn nội dung ưu tiên'])}
                            </div>
                        {/foreach}
                    </div>
                </fieldset>
            {/if}
            <button type="submit" class="btn btn-brand">Lưu môn</button>
        </div>
    </div>
    {$this->Form->end()}
</div>
{literal}
<style>
    .subject-assignments .select2-selection__choice {
        max-width: 100%;
        white-space: normal;
        overflow-wrap: anywhere;
    }
</style>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        if (window.jQuery && window.jQuery.fn.select2) {
            window.jQuery('.subject-select').each(function () {
                window.jQuery(this).select2({
                    width: '100%',
                    maximumSelectionLength: this.classList.contains('subject-recommendation-select') ? 4 : 0
                });
            });
        }
    });
</script>
{/literal}
