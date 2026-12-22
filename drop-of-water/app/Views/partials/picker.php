<?php /** Finds a member and reloads the page for them. @var string $param */ ?>
<div class="picker" data-param="<?= e($param ?? 'member') ?>"><div class="field"><label for="pick">Find the member</label><input id="pick" type="search" autocomplete="off" placeholder="Name, Member ID or phone" <?= !empty($focus) ? 'autofocus' : '' ?>></div><ul hidden></ul></div>
