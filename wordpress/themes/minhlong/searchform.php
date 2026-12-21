<?php
/**
 * Ô tìm kiếm dùng chung (trang 404, widget…): tìm sản phẩm, giống ô tìm trên đầu trang.
 */
?>
<form class="ml-search ml-search-form" role="search" method="get" action="<?php echo esc_url(home_url('/')); ?>">
  <label class="screen-reader-text" for="ml-s3">Tìm kiếm</label>
  <input id="ml-s3" type="search" name="s" value="<?php echo esc_attr(get_search_query()); ?>" placeholder="Tìm camera, đầu ghi, thiết bị mạng…">
  <?php if (class_exists('WooCommerce')) : ?><input type="hidden" name="post_type" value="product"><?php endif; ?>
  <button type="submit" aria-label="Tìm kiếm"><?php echo ml_icon('search'); ?></button>
</form>
