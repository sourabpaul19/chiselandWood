<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title>{{ $q->quotation_no }}</title>
<style>
@page { margin: 28px 32px 40px; }
body { margin: 0; }
@include('admin.quotations._document-css')
.pdf-foot { position: fixed; bottom: -24px; left: 0; right: 0; text-align: center; font-family: DejaVu Sans, sans-serif; font-size: 9px; color: #9a8f88; }
</style>
</head>
<body>
<div class="pdf-foot">{{ $q->quotation_no }} · {{ setting('company_name') }} · {{ setting('company_address') }}</div>
@include('admin.quotations._document', ['q' => $q, 'groups' => $groups, 'forPdf' => true])
</body>
</html>
