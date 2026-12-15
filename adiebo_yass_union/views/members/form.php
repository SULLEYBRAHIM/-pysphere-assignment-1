<?php $v = fn ($k) => old($k, (string) ($member[$k] ?? '')); ?>
<div class="page-head"><div><h1><?= e($title) ?></h1></div></div>
<section class="card">
<form method="post" action="<?= e(url($isNew ? 'members/store' : 'members/update')) ?>">
    <?= csrf_field() ?>
    <?php if (!$isNew): ?><input type="hidden" name="id" value="<?= (int) $member['id'] ?>"><?php endif; ?>
    <div class="form-grid">
        <label>Membership number<input name="membership_no" maxlength="40" value="<?= e($v('membership_no')) ?>"><span class="hint">Leave as suggested or enter the number on the member's card.</span></label>
        <label>Full name<input name="full_name" required maxlength="150" value="<?= e($v('full_name')) ?>"></label>
        <label>Gender<select name="gender"><option value="">Not stated</option><option value="female"<?= selected($v('gender'), 'female') ?>>Female</option><option value="male"<?= selected($v('gender'), 'male') ?>>Male</option></select></label>
        <label>Date of birth<input type="date" name="date_of_birth" value="<?= e($v('date_of_birth')) ?>"></label>
        <label>Phone<input type="tel" name="phone" maxlength="30" value="<?= e($v('phone')) ?>"></label>
        <label>Email<input type="email" name="email" maxlength="150" value="<?= e($v('email')) ?>"></label>
        <label>Occupation<input name="occupation" maxlength="120" value="<?= e($v('occupation')) ?>"></label>
        <label>Family branch<input name="family_branch" maxlength="120" value="<?= e($v('family_branch')) ?>"></label>
        <label class="full">Address<input name="address" maxlength="255" value="<?= e($v('address')) ?>"></label>
        <label>Date joined<input type="date" name="joined_on" required value="<?= e($v('joined_on')) ?>"></label>
        <label>Status<select name="status"><?php foreach (['active' => 'Active', 'inactive' => 'Inactive', 'deceased' => 'Deceased'] as $k => $l): ?><option value="<?= $k ?>"<?= selected($v('status'), $k) ?>><?= $l ?></option><?php endforeach; ?></select></label>
        <label class="check"><input type="checkbox" name="contribution_eligible" value="1"<?= checked((bool) $v('contribution_eligible')) ?>> Charge this member in new member-based campaigns</label>
        <label class="full">Notes<textarea name="notes" maxlength="20000"><?= e($v('notes')) ?></textarea></label>
    </div>
    <div class="form-actions">
        <button type="submit"><?= $isNew ? 'Register member' : 'Save changes' ?></button>
        <a class="btn btn-ghost" href="<?= e($isNew ? url('members') : url('members/show', ['id' => $member['id']])) ?>">Cancel</a>
    </div>
</form>
</section>
