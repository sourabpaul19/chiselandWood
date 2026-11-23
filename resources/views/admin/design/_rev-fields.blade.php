<div class="col-md-3"><label class="form-label">Revision *</label><input name="revision" class="form-control" required maxlength="10" placeholder="R0 / A / P1"></div>
<div class="col-md-3"><label class="form-label">Date *</label><input type="date" name="revision_date" class="form-control" required value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}"></div>
<div class="col-md-6"><label class="form-label">Designer</label><select name="designer_id" class="form-select"><option value="">Me</option>@foreach($designers as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach</select></div>
<div class="col-12"><label class="form-label">What changed</label><input name="change_note" class="form-control" maxlength="500"></div>
<div class="col-12"><label class="form-label">File * <span class="os-muted">PDF, DWG, DXF or image, up to 30 MB</span></label><input type="file" name="file" class="form-control" required accept=".pdf,.dwg,.dxf,.jpg,.jpeg,.png"></div>
