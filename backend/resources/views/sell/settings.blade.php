@extends('layouts.admin')
@section('title', 'How I sell')
@section('body')
<div class="card"><form method="post" class="stack">@csrf<div class="fields"><label>Phone that buyers call<input name="phone" type="tel" required maxlength="40" value="{{ old('phone', $set['phone'] ?? '') }}"></label><label>Delivery costs<input type="number" name="fee" min="0" step="0.01" value="{{ old('fee', $set['fee'] ?? '') }}"></label><label>We deliver to<input name="area" maxlength="200" value="{{ old('area', $set['area'] ?? '') }}"></label></div>
<label class="opt"><input type="checkbox" name="delivery" value="1" @checked($set['delivery'] ?? false)> We usually deliver</label>
<label>How buyers pay you<textarea name="pay" required maxlength="1000" placeholder="Mobile money number and name, bank account, or cash when you collect">{{ old('pay', $set['pay'] ?? '') }}</textarea></label><label>About your farm, shown to everyone<textarea name="about" maxlength="1000">{{ old('about', $set['about'] ?? '') }}</textarea></label>
<p class="small muted">Your phone number and how to pay are shown to a buyer only after you agree on an order. The money goes straight to you.</p><button class="btn">Save</button></form></div>
@endsection
