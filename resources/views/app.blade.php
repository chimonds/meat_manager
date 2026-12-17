<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>{{ $brand['name'] }}</title>
@if ($brand['hasLogo'])
<link rel="icon" href="{{ route('brand.logo', ['v' => $brand['version']]) }}">
@endif
<link rel="stylesheet" href="{{ asset('css/butchery.css') }}?v={{ filemtime(public_path('css/butchery.css')) }}">
<script src="https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js"></script>
</head>
<body>
@verbatim
<div class="app">
<aside class="side" id="side">
<div class="sidetop"><button class="menu" id="sideBtn" type="button" aria-label="Collapse or expand the menu">☰</button><span class="lbl">Menu</span></div>
<nav role="tablist" aria-label="Main menu">
<button role="tab" data-t="sum" title="Summary" aria-selected="true"><span class="lbl">Summary</span></button>
<div class="grp">Operations</div>
<button role="tab" data-t="recv" title="Receiving" aria-selected="false"><span class="lbl">Receiving</span></button>
<button role="tab" data-t="slau" title="Slaughter" aria-selected="false"><span class="lbl">Slaughter</span></button>
<button role="tab" data-t="cold" title="Cold rooms" aria-selected="false"><span class="lbl">Cold rooms</span></button>
<button role="tab" data-t="reg" title="Stock register" aria-selected="false"><span class="lbl">Stock register</span></button>
<button role="tab" data-t="chk" title="Checklist" aria-selected="false"><span class="lbl">Checklist</span></button>
<div class="grp">Sales</div>
<button role="tab" data-t="sales" title="Sales" aria-selected="false"><span class="lbl">Sales</span></button>
<button role="tab" data-t="paysec" title="Payments" aria-selected="false"><span class="lbl">Payments</span></button>
<button role="tab" data-t="mpesa" title="M-Pesa" aria-selected="false"><span class="lbl">M-Pesa</span></button>
<button role="tab" data-t="custsec" title="Customers" aria-selected="false"><span class="lbl">Customers</span></button>
<div class="grp">Finance</div>
<button role="tab" data-t="exps" title="Expenses" aria-selected="false"><span class="lbl">Expenses</span></button>
<button role="tab" data-t="fees" title="Slaughter fees" aria-selected="false"><span class="lbl">Slaughter fees</span></button>
<button role="tab" data-t="pnl" title="Profit and loss" aria-selected="false"><span class="lbl">Profit and loss</span></button>
<div class="grp">Setup</div>
<button role="tab" data-t="sups" title="Suppliers" aria-selected="false"><span class="lbl">Suppliers</span></button>
<button role="tab" data-t="repsec" title="Sales reps" aria-selected="false"><span class="lbl">Sales reps</span></button>
<button role="tab" data-t="prices" title="Prices" aria-selected="false"><span class="lbl">Prices</span></button>
<button role="tab" data-t="expcat" title="Expense categories" aria-selected="false"><span class="lbl">Expense categories</span></button>
<button role="tab" data-t="anim" id="navAnim" hidden title="Animal types" aria-selected="false"><span class="lbl">Animal types</span></button>
<button role="tab" data-t="rsn" id="navRsn" hidden title="Adjustment reasons" aria-selected="false"><span class="lbl">Adjustment reasons</span></button>
<div class="grp" id="grpAdm" hidden>Administration</div>
<button role="tab" data-t="usr" id="navUsr" hidden title="Users" aria-selected="false"><span class="lbl">Users</span></button>
<button role="tab" data-t="rol" id="navRol" hidden title="Roles" aria-selected="false"><span class="lbl">Roles</span></button>
<button role="tab" data-t="appset" id="navSet" hidden title="Settings" aria-selected="false"><span class="lbl">Settings</span></button>
<button role="tab" data-t="texts" id="navTx" hidden title="Translations" aria-selected="false"><span class="lbl">Translations</span></button>
</nav>
@endverbatim
<form method="post" action="{{ route('logout') }}" class="signout">
@csrf
<div class="msg">{!! __('Signed in as :name', ['name' => '<b>'.e($user->name).'</b>']) !!}</div>
<button class="x" type="submit">{{ __('Sign out') }}</button>
</form>
<label class="langf" data-no-i18n>{{ __('Language') }}<select id="langsel">
@foreach (config('app.locales') as $code => $name)
<option value="{{ $code }}" @selected($code === app()->getLocale())>{{ $name }}</option>
@endforeach
</select></label>
@verbatim

</aside>
<div class="scrim" id="scrim" hidden></div>
<main class="main">
<div class="mbar"><button class="menu" id="menuBtn" type="button" aria-label="Open or close the menu" aria-expanded="false">☰</button></div>
<header class="top">
@endverbatim
@include('partials.brand', ['extra' => new \Illuminate\Support\HtmlString('<div id="status" class="msg" role="status">Connecting…</div>')])
@verbatim
<label class="datef">Working date<input type="date" id="date"></label>
</header>
<div class="crumbs" role="navigation" aria-label="Breadcrumb"><button type="button" class="crumbbtn" id="crHome">Home</button><span class="sep">›</span><span id="crSec" aria-current="page">Summary</span><span class="sep" id="crSep2">›</span><span id="crSub">Overview</span></div>

<section id="recv" hidden>
<button class="go" id="openR">Receive animals</button>
<dialog id="rdlg">
<div style="display:flex;justify-content:space-between;align-items:center"><h2 style="margin:0">Receive animals</h2><button class="x" id="closeR" type="button">Close</button></div>
<div id="ddate" class="msg"></div>
<div id="dstat" class="msg" role="status"></div>
<label>Animal type (one type per delivery)<select id="ran"></select></label>
<label>Supplier<select id="sup"></select></label>
<label id="supnl" hidden>New supplier name<input id="supnew" autocomplete="off"></label>
<div class="row2">
<label>Tag<input id="gt" autocomplete="off"></label>
<label>Live weight (kg)<input id="gw" type="number" inputmode="decimal" min="0" step="0.1"></label>
</div>
<label>Gender<select id="gg"><option value="M">Male</option><option value="F">Female</option></select></label>
<label>Condition<select id="gc"><option value="fit">Fit to slaughter</option><option value="recovering">Recovering (hold)</option><option value="sick">Sick (do not slaughter)</option></select></label>
<button class="x" id="addG" type="button" style="padding:9px 14px;margin-bottom:8px">Add animal</button>
<div id="gl" class="msg">No animals added yet.</div>
<label>Total price paid<input id="cost" type="number" inputmode="decimal" min="0"></label>
<div id="avgp" class="msg"></div>
<button class="go" id="saveR">Save delivery</button>
</dialog>
<dialog id="redlg">
<div style="display:flex;justify-content:space-between;align-items:center"><h2 style="margin:0">Edit delivery</h2><button class="x" id="closeRE" type="button">Close</button></div>
<div id="reinfo" class="msg"></div>
<div id="restat" class="msg" role="status"></div>
<label>Delivery date *<input id="redate" type="date"></label>
<label>Supplier *<input id="resup" autocomplete="off" list="resups"></label>
<datalist id="resups"></datalist>
<label>Total price paid<input id="recost" type="number" inputmode="decimal" min="0"></label>
<h2>Animals</h2>
<div class="msg">Animals already slaughtered stay as recorded. The others can be changed or removed.</div>
<div class="wrap" id="relist"></div>
<button class="x" id="addRE" type="button" style="padding:9px 14px;margin:8px 0 14px">Add animal</button>
<button class="go" id="saveRE">Save changes</button>
</dialog>
<div class="filters">
<div class="row2">
<label>From<input type="date" id="rfrom"></label>
<label>To<input type="date" id="rto"></label>
</div>
<label>Animal type<select id="rani"></select></label>
<label>Condition<select id="rcond"><option value="">All</option><option value="fit">Fit to slaughter</option><option value="recovering">Recovering</option><option value="sick">Sick</option></select></label>
<label>Supplier<select id="rsup"></select></label>
<label>Search animal by tag (all dates)<input id="rtag" autocomplete="off" placeholder="Type the tag number"></label>
</div>
<div style="display:flex;justify-content:flex-end;align-items:center;gap:8px;flex-wrap:wrap;margin-top:10px"><span id="rxmsg" class="msg" role="status"></span><button class="x" id="rXlsx" type="button">Download Excel</button></div>
<div class="wrap" id="listR"></div>
</section>

<section id="slau" hidden>
<div class="stats" id="slstats"></div>
<button class="go" id="openS" style="margin-top:14px">Record slaughter</button>
<dialog id="sdlg">
<div style="display:flex;justify-content:space-between;align-items:center"><h2 style="margin:0">Record slaughter</h2><button class="x" id="closeS" type="button">Close</button></div>
<div id="sdate" class="msg"></div>
<div id="sstat" class="msg" role="status"></div>
<div class="msg" id="slim"></div>
<label>Search animal by tag<input id="tagq" autocomplete="off" placeholder="Type the tag number"></label>
<div id="tagres" class="msg"></div>
<label>Delivery<select id="lotsel"></select></label>
<label>Animal<select id="goatsel"></select></label>
<label>Live weight (kg) *<input id="slk" type="number" inputmode="decimal" min="0" step="0.1"></label>
<label>Carcass weight (kg) *<input id="ckg" type="number" inputmode="decimal" min="0" step="0.1"></label>
<label>Tripe (Matumbo) weight (kg) *<input id="tkg" type="number" inputmode="decimal" min="0" step="0.1"></label>
<label>Cold room (carcass and tripe (Matumbo)) *<select id="crsel"></select></label>
<label class="chk"><input type="checkbox" id="cond"> Condemned or rejected</label>
<label>Slaughter owner<select id="slow"></select></label>
<label>Slaughter guy<select id="slsg"></select></label>
<label>Vet<select id="slvet"></select></label>
<div id="slfee" class="msg"></div>
<button class="go" id="saveS2" style="margin-bottom:8px">Save and add next</button>
<button class="go" id="saveS" style="background:none;color:var(--rd);border:1px solid var(--rd)">Save and close</button>
</dialog>
<div class="filters">
<label>Supplier<select id="ssup"></select></label>
<label>Animal type<select id="sani"></select></label>
<label>Yield check<select id="syld"><option value="">All animals</option><option value="bad">Carcass outside the usual yield for its animal type</option><option value="ok">Carcass within the usual yield</option></select></label>
<label>Search animal by tag (all dates)<input id="ssearch" autocomplete="off" placeholder="Type the tag number"></label>
<div class="row2">
<label>From<input type="date" id="sfrom"></label>
<label>To<input type="date" id="sto"></label>
</div>
</div>
<div class="wrap" id="listS"></div>
</section>

<dialog id="sedlg">
<div style="display:flex;justify-content:space-between;align-items:center"><h2 style="margin:0">Edit slaughter entry</h2><button class="x" id="closeSE" type="button">Close</button></div>
<div id="seinfo" class="msg"></div>
<div id="sestat" class="msg" role="status"></div>
<label>Slaughter date *<input id="sedate" type="date"></label>
<label>Live weight (kg) *<input id="sek" type="number" inputmode="decimal" min="0" step="0.1"></label>
<label>Carcass weight (kg) *<input id="sec" type="number" inputmode="decimal" min="0" step="0.1"></label>
<label>Tripe (Matumbo) weight (kg) *<input id="set" type="number" inputmode="decimal" min="0" step="0.1"></label>
<label>Cold room *<select id="secr"></select></label>
<label class="chk"><input type="checkbox" id="second"> Condemned or rejected</label>
<label>Slaughter owner<select id="seow"></select></label>
<label>Slaughter guy<select id="sesg"></select></label>
<label>Vet<select id="sevet"></select></label>
<div class="msg">Changing a provider moves the unpaid fees to them. Paid fees stay with whoever was paid.</div>
<button class="go" id="saveSE">Save changes</button>
</dialog>

<section id="sum">
<div class="filters">
<div class="row2">
<label>From<input type="date" id="mfrom"></label>
<label>To<input type="date" id="mto"></label>
</div>
</div>
<div class="stats tgstats" id="tgstats" hidden></div>
<div class="stats" id="stats"></div>
<div class="charts" id="charts"></div>
</section>

<section id="sales" hidden>
<div class="stats" id="lstats"></div>
<button class="go" id="openL" style="margin-top:14px">Record sale</button>
<dialog id="ldlg" class="saledlg">
<div class="dhead"><h2 style="margin:0" id="lttl">Record sale</h2><span id="ldate" class="msg"></span><button class="x" id="closeL" type="button">Close</button></div>
<label id="ldl" hidden>Sale date *<input id="ldin" type="date"></label>
<div id="lstat" class="msg" role="status"></div>
<div class="row2">
<label>Customer *<select id="lcust"></select></label>
<label>Sales rep *<select id="lrep"></select></label>
</div>
<label id="lnewl" hidden>New customer name<input id="lnew" autocomplete="off"></label>
<div id="lcredit" class="msg"></div>
<div class="row2">
<label>Animal type<select id="lan"></select></label>
<label>Item<select id="litem"><option>Carcass</option><option>Head</option><option>Skin</option><option value="Tripe">Tripe (Matumbo)</option><option>Other</option><option value="Live">Live animal</option></select></label>
</div>
<div id="llive" hidden>
<div class="row2">
<label>Find an animal by tag<input id="ltag" autocomplete="off" placeholder="Type the tag number"></label>
<label>Delivery the animals come from *<select id="llot"></select></label>
</div>
<div id="ltagres" class="msg"></div>
<div class="msg">Tick the animals sold. Animals already slaughtered or sold are not listed.</div>
<div id="lanims" class="lanims"></div>
<label>Price agreed with the buyer (for all the animals ticked) *<input id="lagreed" type="number" inputmode="decimal" min="0"></label>
</div>
<div class="row2" id="lqrow">
<label>Quantity *<input id="lqty" type="number" inputmode="decimal" min="0" step="0.1"></label>
<label>Unit<select id="lunit"><option>kg</option><option>pcs</option></select></label>
</div>
<div id="lstock" class="msg"></div>
<div class="row2">
<label id="lpll">Price list *<select id="lpl"></select></label>
<label id="lprl">Price per unit<input id="lprice" type="number" inputmode="decimal" min="0" readonly></label>
</div>
<div id="lpn" class="msg"></div>
<label>Amount paid now (empty = nothing paid; walk-in customers pay in full)<input id="lpaid" type="number" inputmode="decimal" min="0"></label>
<div class="dfoot"><div id="ltot" class="msg"></div><button class="go" id="saveL">Save sale</button></div>
</dialog>
<div class="filters">
<label>Search by customer<input id="lcq" autocomplete="off" placeholder="Type a customer name"></label>
<div class="row2">
<label>From<input type="date" id="lfrom"></label>
<label>To<input type="date" id="lto"></label>
</div>
</div>
<div class="wrap" id="listL"></div>
<h2>Credit and debit adjustments</h2>
<div class="wrap" id="listAdj"></div>
<dialog id="adjdlg">
<div style="display:flex;justify-content:space-between;align-items:center"><h2 style="margin:0">Adjust sale</h2><button class="x" id="closeAdj" type="button">Close</button></div>
<div id="adjinfo" class="msg"></div>
<div id="adjstat" class="msg" role="status"></div>
<div id="adjdtxt" class="msg"></div>
<label id="adjdl">Date *<input id="adjdate" type="date"></label>
<label>Type *<select id="adjtype"><option value="credit">Credit (reduces what the customer owes)</option><option value="debit">Debit (increases what the customer owes)</option></select></label>
<label>Amount *<input id="adjamt" type="number" inputmode="decimal" min="0" step="0.01"></label>
<label>Reason *<input id="adjwhy" autocomplete="off"></label>
<div id="adjafter" class="msg"></div>
<button class="go" id="saveAdj">Save adjustment</button>
</dialog>
</section>

<section id="paysec" hidden>
<div class="stats" id="pstats"></div>
<button class="go" id="openP" style="margin-top:14px">Record payment</button>
<dialog id="pdlg">
<div style="display:flex;justify-content:space-between;align-items:center"><h2 style="margin:0" id="pttl">Record payment</h2><button class="x" id="closeP" type="button">Close</button></div>
<div id="pdate" class="msg"></div>
<label id="pdl" hidden>Payment date *<input id="pdin" type="date"></label>
<div id="pstat" class="msg" role="status"></div>
<label>Customer<select id="pcust"></select></label>
<div id="pinfo" class="msg"></div>
<label>Amount received<input id="pamt" type="number" inputmode="decimal" min="0"></label>
<label>Method<select id="pmeth"><option>Cash</option><option>Mobile money</option><option>Bank</option><option>Other</option></select></label>
<label>Note (optional)<input id="pnote" autocomplete="off"></label>
<button class="go" id="saveP">Save payment</button>
</dialog>
<div class="filters">
<div class="row2">
<label>From<input type="date" id="pfrom"></label>
<label>To<input type="date" id="pto"></label>
</div>
</div>
<div class="wrap" id="listP"></div>
</section>

<section id="mpesa" hidden>
<div class="stats" id="mpstats"></div>
<div class="mpup" id="mpup">
<h2>Upload an M-Pesa statement</h2>
<div class="msg">Choose the Excel statement (.xlsx): the daily M-Pesa statement or the full statement (Statement_All_Transactions). The transactions on its merchant account sheet are saved. Transactions already saved are skipped, so uploading the same or an overlapping statement adds nothing twice. The password is only needed for statements that have one; the last password that worked is filled in for you.</div>
<div class="row2">
<label>M-Pesa statement<input id="mpfile" type="file" accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.ms-excel"></label>
<label>Statement password<input id="mppass" autocomplete="off" spellcheck="false"></label>
</div>
<button class="go" id="mpsend" type="button" style="width:auto">Upload statement</button>
<div id="mpstat" class="msg" role="status"></div>
</div>
<div class="filters">
<div class="row2">
<label>From<input type="date" id="mpfrom"></label>
<label>To<input type="date" id="mpto"></label>
</div>
<label>Show<select id="mpview"><option value="ins" selected>Customer insights</option><option value="tx">Each transaction</option><option value="payer">Totals per payer</option></select></label>
<label id="mpql">Search<input id="mpq" autocomplete="off" placeholder="Receipt, payer, details, status or type"></label>
</div>
<div id="mppayer" class="mppayer" hidden><button class="x" id="mpback" type="button">Back to all payers</button> <b id="mppname"></b></div>
<div class="wrap" id="mplist"></div>
<div id="mpins" hidden></div>
</section>

<section id="custsec" hidden>
<button class="go" id="openCu">Add customer</button>
<dialog id="cudlg">
<div style="display:flex;justify-content:space-between;align-items:center"><h2 id="cuttl" style="margin:0">Add customer</h2><button class="x" id="closeCu" type="button">Close</button></div>
<div id="custat" class="msg" role="status"></div>
<label>Customer name<input id="cuname" autocomplete="off"></label>
<label>Phone (optional)<input id="cuphone" type="tel" autocomplete="off"></label>
<label>Opening balance (amount the customer already owes, 0 if none) *<input id="cuob" type="number" inputmode="decimal" min="0" step="0.01"></label>
<label>Credit limit (leave empty for no limit)<input id="cucl" type="number" inputmode="decimal" min="0"></label>
<label>Sales rep *<select id="curep"></select></label>
<label>Price list<select id="cupl"></select></label>
<label style="display:flex;gap:8px;align-items:center"><input type="checkbox" id="cuactive" style="width:auto;margin:0"> Active: sales can be made to this customer</label>
<div class="msg">A customer who is switched off cannot buy, but can still pay what they owe.</div>
<button class="go" id="saveCu">Save customer</button>
</dialog>
<div class="filters">
<label>Search by name or phone<input id="cfq" autocomplete="off" placeholder="Type a name or phone number"></label>
<label>Sales rep<select id="cfrep"></select></label>
<label>Price list<select id="cfpl"></select></label>
<label>Status<select id="cfact"><option value="">All customers</option><option value="on">Active</option><option value="off">Switched off</option></select></label>
<label>Balance<select id="cfbal"><option value="">All customers</option><option value="owing">Owing money</option><option value="over">Over credit limit</option></select></label>
</div>
<div class="wrap" id="culist"></div>
</section>

<section id="repsec" hidden>
<button class="go" id="openRep">Add sales rep</button>
<dialog id="rpdlg">
<div style="display:flex;justify-content:space-between;align-items:center"><h2 style="margin:0">Add sales rep</h2><button class="x" id="closeRep" type="button">Close</button></div>
<div id="repstat" class="msg" role="status"></div>
<label>Sales rep name<input id="repadd" autocomplete="off"></label>
<label>Cold room (this rep sells only from it) *<select id="repcr"></select></label>
<button class="go" id="addRep">Save sales rep</button>
</dialog>
<dialog id="erdlg">
<div style="display:flex;justify-content:space-between;align-items:center"><h2 style="margin:0">Edit sales rep</h2><button class="x" id="closeEr" type="button">Close</button></div>
<div id="erstat" class="msg" role="status"></div>
<label>Sales rep name<input id="eradd" autocomplete="off"></label>
<label>Cold room (this rep sells only from it) *<select id="ercr"></select></label>
<button class="go" id="saveEr">Save changes</button>
</dialog>
<div class="filters">
<label>Sales rep<select id="rpsel"></select></label>
<div class="row2">
<label>From<input type="date" id="rpfrom"></label>
<label>To<input type="date" id="rpto"></label>
</div>
</div>
<div class="msg">Dates filter by the date of the sale. Leave both empty to see all sales. Tap a sales rep to see their sales.</div>
<div class="wrap" id="replist"></div>
</section>

<section id="prices" hidden>
<div id="plmanage" hidden>
<button class="go" id="addPl">Add price list</button>
</div>
<dialog id="npdlg">
<div style="display:flex;justify-content:space-between;align-items:center"><h2 style="margin:0">Add price list</h2><button class="x" id="closeNp" type="button">Close</button></div>
<div id="npstat" class="msg" role="status"></div>
<label>Price list name<input id="plnew" autocomplete="off" placeholder="For example Hotels"></label>
<label>Retail or wholesale<select id="plkind"><option value="retail">Retail</option><option value="wholesale">Wholesale</option></select></label>
<div class="msg">Prices are set for each animal type. They are optional now; you can edit them later.</div>
<div id="npgrid"></div>
<button class="go" id="saveNp">Save price list</button>
</dialog>
<div id="pllist"></div>
<h2>Walk-in customers</h2>
<label>Walk-in customers use this price list<select id="plwalk"></select></label>
<div class="msg">Choose each customer’s price list in the Customers tab. Customers without one use the walk-in price list.</div>
<dialog id="cdlg">
<div style="display:flex;justify-content:space-between;align-items:center"><h2 id="cname" style="margin:0">Prices</h2><button class="x" id="closeC" type="button">Close</button></div>
<div id="cstat" class="msg" role="status"></div>
<label>Retail or wholesale<select id="prkind"><option value="retail">Retail</option><option value="wholesale">Wholesale</option></select></label>
<div id="prgrid"></div>
<button class="go" id="savePr">Save prices</button>
</dialog>
</section>

<section id="cold" hidden>
<button class="go" id="openCr">Add cold room</button>
<dialog id="crdlg">
<div style="display:flex;justify-content:space-between;align-items:center"><h2 id="crttl" style="margin:0">Add cold room</h2><button class="x" id="closeCr" type="button">Close</button></div>
<div id="crstat" class="msg" role="status"></div>
<label>Cold room name<input id="cradd" autocomplete="off"></label>
<div class="msg">Opening goat stock already in the room, and what it cost in total (0 if empty) *. For other animal types, add opening stock with Adjust stock.</div>
<div class="row2">
<label>Carcass (kg)<input id="crob1" type="number" inputmode="decimal" min="0" step="0.1"></label>
<label>Carcass cost<input id="crc1" type="number" inputmode="decimal" min="0" step="0.01"></label>
</div>
<div class="row2">
<label>Tripe (Matumbo) (kg)<input id="crob2" type="number" inputmode="decimal" min="0" step="0.1"></label>
<label>Tripe (Matumbo) cost<input id="crc2" type="number" inputmode="decimal" min="0" step="0.01"></label>
</div>
<div class="row2">
<label>Heads (pcs)<input id="crob3" type="number" inputmode="numeric" min="0" step="1"></label>
<label>Heads cost<input id="crc3" type="number" inputmode="decimal" min="0" step="0.01"></label>
</div>
<div class="row2">
<label>Skins (pcs)<input id="crob4" type="number" inputmode="numeric" min="0" step="1"></label>
<label>Skins cost<input id="crc4" type="number" inputmode="decimal" min="0" step="0.01"></label>
</div>
<button class="go" id="addCr">Save cold room</button>
</dialog>
<div class="msg">Stock in each cold room: what was stored at slaughter, less what the sales reps assigned to that room have sold.</div>
<div id="crlist"></div>
<h2>Stock adjustments</h2>
<div class="wrap" id="listSA"></div>
<h2>Stock transfers between cold rooms</h2>
<div class="wrap" id="listTR"></div>
<dialog id="trdlg">
<div style="display:flex;justify-content:space-between;align-items:center"><h2 style="margin:0">Transfer stock</h2><button class="x" id="closeTR" type="button">Close</button></div>
<div id="trinfo" class="msg"></div>
<div id="trstat" class="msg" role="status"></div>
<label>Animal type *<select id="tran"></select></label>
<label>Item *<select id="tritem"><option>Carcass</option><option value="Tripe">Tripe (Matumbo)</option><option>Head</option><option>Skin</option></select></label>
<label>Move to *<select id="trto"></select></label>
<label>Quantity *<input id="trqty" type="number" inputmode="decimal" min="0" step="0.1"></label>
<label>Note (optional)<input id="trwhy" autocomplete="off"></label>
<div id="trafter" class="msg"></div>
<button class="go" id="saveTR">Transfer</button>
</dialog>
<dialog id="sadlg">
<div style="display:flex;justify-content:space-between;align-items:center"><h2 style="margin:0">Adjust cold room stock</h2><button class="x" id="closeSA" type="button">Close</button></div>
<div id="sainfo" class="msg"></div>
<div id="sastat" class="msg" role="status"></div>
<div id="sadtxt" class="msg"></div>
<input id="sadate" type="hidden">
<label>Animal type *<select id="saan"></select></label>
<label>Item *<select id="saitem"><option>Carcass</option><option value="Tripe">Tripe (Matumbo)</option><option>Head</option><option>Skin</option></select></label>
<label>Change *<select id="satype"><option value="out">Remove stock (loss, spoilage, count difference)</option><option value="in">Add stock (found, transferred in)</option></select></label>
<label>Quantity *<input id="saqty" type="number" inputmode="decimal" min="0" step="0.1"></label>
<label id="sacl" hidden>Cost of the stock added (0 if none)<input id="sacost" type="number" inputmode="decimal" min="0" step="0.01"></label>
<label>Reason *<select id="sareason"></select></label>
<label id="sadetl">Details<input id="sawhy" autocomplete="off"></label>
<div id="saafter" class="msg"></div>
<button class="go" id="saveSA">Save adjustment</button>
</dialog>
</section>

<section id="custprof" hidden>
<button class="x" id="pfBack" type="button">← Back to customers</button>
<h2 id="pfname" style="margin:10px 0 2px"></h2>
<div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap">
<div id="pfinfo" class="msg" style="margin:0"></div>
<span style="display:flex;gap:8px;flex-wrap:wrap"><button class="go" id="pfOpenSg" style="width:auto;margin:0;flex:none">Generate statement</button>
<button class="go" id="pfPay" style="width:auto;margin:0;flex:none">Record payment</button></span>
</div>
<div class="stats" id="pfstats"></div>
<h2>Sales and payments</h2>
<div id="pfsales"></div>
<dialog id="sgdlg">
<div style="display:flex;justify-content:space-between;align-items:center"><h2 style="margin:0">Generate statement</h2><button class="x" id="closeSg" type="button">Close</button></div>
<div class="row2">
<label>From<input type="date" id="pffrom"></label>
<label>To<input type="date" id="pfto"></label>
</div>
<div class="msg">Leave both dates empty for the full history.</div>
<button class="go" id="pfStmt">Generate statement</button>
</dialog>
<dialog id="stdlg">
<div class="noprint" style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap"><h2 style="margin:0">Statement</h2><span><button class="x" id="stPrint" type="button">Download PDF</button> <button class="x" id="stXlsx" type="button">Download Excel</button> <button class="x" id="stClose" type="button">Close</button></span></div>
<div id="stmsg" class="msg noprint" role="status"></div>
<div id="stbody"></div>
</dialog>
</section>

<section id="exps" hidden>
<div class="stats" id="exstats"></div>
<div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:14px">
<button class="go" id="openEx" style="width:auto;margin:0">Add expense</button>
</div>
<dialog id="exdlg">
<div style="display:flex;justify-content:space-between;align-items:center"><h2 style="margin:0" id="exttl">Add expense</h2><button class="x" id="closeEx" type="button">Close</button></div>
<div id="exstat" class="msg" role="status"></div>
<div id="exdtxt" class="msg"></div>
<label id="exdl">Date *<input type="date" id="exdt"></label>
<label>Category *<select id="excat"></select></label>
<label>Amount *<input id="examt" type="number" inputmode="decimal" min="0" step="0.01"></label>
<label>Description (optional)<input id="exnote" autocomplete="off"></label>
<button class="go" id="saveEx">Save expense</button>
</dialog>
<div class="filters">
<label>Category<select id="exfcat"></select></label>
<div class="row2">
<label>From<input type="date" id="exfrom"></label>
<label>To<input type="date" id="exto"></label>
</div>
</div>
<div id="excharts" class="charts"></div>
<div class="wrap" id="listEx"></div>
</section>

<section id="expcat" hidden>
<button class="go" id="openEc">Add category</button>
<dialog id="ecdlg">
<div style="display:flex;justify-content:space-between;align-items:center"><h2 id="ecttl" style="margin:0">Add category</h2><button class="x" id="closeEc" type="button">Close</button></div>
<div id="ecstat" class="msg" role="status"></div>
<label>Category name<input id="ecname" autocomplete="off"></label>
<label>Parent category (optional)<select id="ecpar"></select></label>
<label class="chk"><input type="checkbox" id="ecgrp"> Placeholder: only groups other categories, no expenses recorded directly</label>
<button class="go" id="saveEc">Save category</button>
</dialog>
<div id="eclist"></div>
</section>

<section id="reg" hidden>
<div class="filters"><div class="row2">
<label>From<input type="date" id="rgfrom"></label>
<label>To<input type="date" id="rgto"></label>
</div>
<label>Cold room<select id="rgcr"></select></label>
<label>Animal type<select id="rgan"></select></label>
<label class="chk"><input type="checkbox" id="rgall" style="width:auto;margin:0"> Show days with no stock movement</label>
</div>
<h2>Carcass (kg)</h2>
<div class="stats" id="rgstats"></div>
<div class="wrap" id="rgtab"></div>
<h2>Tripe (Matumbo) (kg)</h2>
<div class="stats" id="rgstatsT"></div>
<div class="wrap" id="rgtabT"></div>
<h2>Heads (pcs)</h2>
<div class="stats" id="rgstatsH"></div>
<div class="wrap" id="rgtabH"></div>
<h2>Skins (pcs)</h2>
<div class="stats" id="rgstatsS"></div>
<div class="wrap" id="rgtabS"></div>
<div class="msg">Balance b/f is the stock at the end of the previous day. New stock is carcass or tripe (Matumbo) (in kg), or heads and skins (one of each per animal), from animals slaughtered that day. Total carcass is balance b/f plus new stock. Balance after sales is what is left at the end of the day. Adjustments are stock corrections and transfers (negative means stock taken out). Opening stock set on a cold room is goat stock and counts in the first balance b/f.</div>
</section>

<section id="chk" hidden>
<div class="filters"><div class="row2"><label>Date<input type="date" id="ckdate"></label></div></div>
<div class="stats" id="ckstats"></div>
<button class="go" id="openCk" hidden>Add checklist item</button>
<div id="cklist"></div>
<dialog id="ckdlg">
<div style="display:flex;justify-content:space-between;align-items:center"><h2 id="ckttl" style="margin:0">Add checklist item</h2><button class="x" id="closeCk" type="button">Close</button></div>
<div id="ckstat" class="msg" role="status"></div>
<label>Task *<input id="ckname" autocomplete="off"></label>
<label>When *<select id="ckwhen"><option>Morning</option><option>During the day</option><option>Closing</option><option>Anytime</option></select></label>
<button class="go" id="saveCk">Save item</button>
</dialog>
</section>

<section id="pnl" hidden>
<div class="filters"><div class="row2">
<label>From<input type="date" id="pnfrom"></label>
<label>To<input type="date" id="pnto"></label>
</div></div>
<div class="stats" id="pnstats"></div>
<div class="wrap"><table id="pntab"></table></div>
<div id="pnnote" class="msg"></div>
<h2>How animal cost is charged to sales</h2>
<div class="msg">The purchase cost of each animal (delivery total paid ÷ animals in the delivery) is split between its carcass, tripe (Matumbo), head and skin using the shares of its animal type below. When a product is sold, it is charged at the average cost per kg (or per head or skin) of that animal type's product in the sales rep's cold room, including the opening stock cost. Administrators change the shares on the Animal types page.</div>
<div class="wrap" id="alinfo"></div>
<h2>Data checks</h2>
<div id="pnchk"></div>
</section>

<section id="fees" hidden>
<div class="stats" id="fstats"></div>
<div class="msg">Each slaughtered animal owes the slaughter owner, the slaughter guy and the vet the fees set for its animal type. Pay a provider for what they are owed with Pay.</div>
<h2>Service providers</h2>
<button class="go" id="openPv">Add provider</button>
<div class="wrap" id="pvlist"></div>
<dialog id="pvdlg">
<div style="display:flex;justify-content:space-between;align-items:center"><h2 id="pvttl" style="margin:0">Add provider</h2><button class="x" id="closePv" type="button">Close</button></div>
<div id="pvstat" class="msg" role="status"></div>
<label>Name *<input id="pvname" autocomplete="off"></label>
<label>Paid as *<select id="pvrole"><option value="owner">Slaughter owner</option><option value="slaughter">Slaughter guy</option><option value="vet">Vet</option></select></label>
<label>Phone (optional)<input id="pvphone" type="tel" autocomplete="off"></label>
<label class="chk"><input type="checkbox" id="pvactive" checked> Active (offered when recording a slaughter)</label>
<button class="go" id="savePv">Save provider</button>
</dialog>
<dialog id="fpdlg">
<div style="display:flex;justify-content:space-between;align-items:center"><h2 id="fpttl" style="margin:0">Pay provider</h2><button class="x" id="closeFp" type="button">Close</button></div>
<div id="fpstat" class="msg" role="status"></div>
<div class="msg">Tick the fees this payment covers. All unpaid fees are ticked, oldest first.</div>
<div class="wrap" id="fplist"></div>
<div id="fptot" class="msg"></div>
<div id="fpdtxt" class="msg"></div>
<input id="fpdate" type="hidden">
<label>Method<select id="fpmeth"><option value="Cash">Cash</option><option value="Mobile money">Mobile money</option><option value="Bank">Bank</option><option value="Other">Other</option></select></label>
<label>Note (optional)<input id="fpnote" autocomplete="off"></label>
<button class="go" id="saveFp">Save payment</button>
</dialog>
<h2>Fees</h2>
<div class="filters"><div class="row2">
<label>From<input type="date" id="ffrom"></label>
<label>To<input type="date" id="fto"></label>
</div>
<div class="row2">
<label>Provider<select id="fprov"></select></label>
<label>Status<select id="fstatus"><option value="">All</option><option value="unpaid">Unpaid</option><option value="paid">Paid</option></select></label>
</div></div>
<div class="wrap" id="flist"></div>
<h2>Payments to providers</h2>
<div class="wrap" id="fplistAll"></div>
</section>

<section id="rsn" hidden>
<div class="msg">Offered when stock in a cold room is removed or added. Changing or removing a reason does not change adjustments already saved.</div>
<button class="go" id="openRsn">Add reason</button>
<div class="filters"><div class="row2">
<label>Offered when<select id="rsnfdir"><option value="">Any time</option><option value="out">Removing stock</option><option value="in">Adding stock</option><option value="both">Removing or adding stock</option></select></label>
<label>Details<select id="rsnfdet"><option value="">All reasons</option><option value="req">Must be entered</option><option value="opt">Optional</option></select></label>
</div>
<label>Search<input id="rsnq" autocomplete="off" placeholder="Search the reason"></label>
</div>
<div id="rsnstats" class="msg"></div>
<div class="wrap" id="rsnlist"></div>
<dialog id="rsndlg">
<div style="display:flex;justify-content:space-between;align-items:center"><h2 id="rsnttl" style="margin:0">Add reason</h2><button class="x" id="closeRsn" type="button">Close</button></div>
<div id="rsnstat" class="msg" role="status"></div>
<label>Reason *<input id="rsnname" maxlength="80" autocomplete="off" placeholder="For example Spoiled"></label>
<label>Offered when *<select id="rsndir"><option value="out">Removing stock</option><option value="in">Adding stock</option><option value="both">Removing or adding stock</option></select></label>
<label>Position in the list<input id="rsnpos" type="number" inputmode="numeric" min="0" step="1"></label>
<label class="chk"><input type="checkbox" id="rsndetail"> Details must be entered with this reason</label>
<button class="go" id="saveRsn">Save reason</button>
</dialog>
</section>

<section id="texts" hidden>
<div class="msg">Change the words the app shows, in any language. A change shows when a page is opened again, and in the Android app when it next refreshes. Reset goes back to the original wording.</div>
<div class="filters"><div class="row2">
<label>Language<select id="txlang"></select></label>
<label>Show<select id="txshow"><option value="">All texts</option><option value="changed">Changed only</option><option value="missing">Not translated</option></select></label>
</div>
<label>Search<input id="txq" autocomplete="off" placeholder="Search the English text or the translation"></label>
</div>
<div id="txstats" class="msg"></div>
<div class="wrap" id="txlist"></div>
<dialog id="txdlg">
<div style="display:flex;justify-content:space-between;align-items:center"><h2 style="margin:0">Edit translation</h2><button class="x" id="closeTx" type="button">Close</button></div>
<div id="txstat" class="msg" role="status"></div>
<h3 class="txh">English</h3>
<div class="txbox" id="txen" data-no-i18n></div>
<h3 class="txh">Original</h3>
<div class="txbox" id="txorig" data-no-i18n></div>
<label>New wording *<textarea id="txval" rows="4"></textarea></label>
<div id="txph" class="msg"></div>
<button class="go" id="saveTx">Save translation</button>
<button class="go" id="resetTx" style="background:none;color:var(--rd);border:1px solid var(--rd)">Reset to original</button>
</dialog>
</section>

<section id="appset" hidden>
<h2>Name, description and logo</h2>
<div class="msg">Shown at the top of every page, on the sign-in page, as the browser tab icon, and in the Android app. Leave the name or description empty to use the standard one.</div>
<div id="setstat" class="msg" role="status"></div>
<label>Application name<input id="setname" maxlength="80" autocomplete="off" placeholder="ButcheryPro"></label>
<label>Description<input id="setdesc" maxlength="160" autocomplete="off" placeholder="Receiving, slaughter, sales and payments"></label>
<div class="setlogo">
<div class="logo" id="setprev" aria-hidden="true"></div>
<div>
<label>Logo (PNG, JPG, WebP or GIF, 512 KB at most; a square picture looks best)<input id="setfile" type="file" accept="image/png,image/jpeg,image/webp,image/gif"></label>
<label class="chk"><input type="checkbox" id="setnologo"> Remove the logo (show the standard one)</label>
</div>
</div>
<button class="go" id="saveSet" style="width:auto">Save settings</button>
<h2>Daily profit target</h2>
<div class="msg">The net profit you aim to make each day. The Summary page shows the net profit on the working date and the average per day against it, to everyone who can see Profit and loss. Leave it empty or 0 to hide it.</div>
<div id="tgstat" class="msg" role="status"></div>
<label>Net profit target per day<input id="settarget" type="number" inputmode="decimal" min="0" step="1"></label>
<button class="go" id="saveTarget" style="width:auto">Save target</button>
<h2>Restock warning</h2>
<div class="msg">The Summary page shows how many days of stock are left for each animal type. Those with fewer days left than this are shown in red. Enter 0 for no warning.</div>
<div id="rwstat" class="msg" role="status"></div>
<label>Warn when fewer days of stock are left than<input id="setrestock" type="number" inputmode="numeric" min="0" step="1"></label>
<button class="go" id="saveRestock" style="width:auto">Save restock warning</button>
</section>

<section id="anim" hidden>
<button class="go" id="openAn">Add animal type</button>
<div class="msg">Each delivery is of one animal type. Stock, prices and costs are kept separately for each animal type. The limits are checked when a slaughter is recorded.</div>
<dialog id="andlg">
<div style="display:flex;justify-content:space-between;align-items:center"><h2 id="anttl" style="margin:0">Add animal type</h2><button class="x" id="closeAn" type="button">Close</button></div>
<div id="anstat" class="msg" role="status"></div>
<label>Name<input id="anname" autocomplete="off" placeholder="For example Camel"></label>
<div class="row2">
<label>Carcass at most (% of live weight)<input id="anpct" type="number" inputmode="decimal" min="1" max="100" step="0.5"></label>
<label>Tripe (Matumbo) at most (kg, empty for no limit)<input id="antmax" type="number" inputmode="decimal" min="0" step="0.5"></label>
</div>
<label>Lightest live weight to slaughter (kg, empty for no minimum)<input id="anmin" type="number" inputmode="decimal" min="0" step="0.5"></label>
<div class="row2">
<label>Usual yield from (%)<input id="anylo" type="number" inputmode="decimal" min="0" max="100" step="0.5"></label>
<label>Usual yield to (%)<input id="anyhi" type="number" inputmode="decimal" min="0" max="100" step="0.5"></label>
</div>
<div class="msg">How the purchase cost of each animal is split between its carcass, tripe (Matumbo), head and skin. The four shares must add up to 100.</div>
<div class="row2">
<label>Carcass %<input id="anac" type="number" inputmode="decimal" min="0" max="100" step="1"></label>
<label>Tripe (Matumbo) %<input id="anat" type="number" inputmode="decimal" min="0" max="100" step="1"></label>
</div>
<div class="row2">
<label>Head %<input id="anah" type="number" inputmode="decimal" min="0" max="100" step="1"></label>
<label>Skin %<input id="anas" type="number" inputmode="decimal" min="0" max="100" step="1"></label>
</div>
<div class="msg">Slaughter fees charged for each animal of this type (0 if none). They are recorded as expenses when the animal is slaughtered, condemned or not.</div>
<div class="row2">
<label>Slaughter owner fee<input id="anfo" type="number" inputmode="decimal" min="0" step="1"></label>
<label>Slaughter guy fee<input id="anfs" type="number" inputmode="decimal" min="0" step="1"></label>
</div>
<label>Vet fee<input id="anfv" type="number" inputmode="decimal" min="0" step="1"></label>
<button class="go" id="saveAn">Save animal type</button>
</dialog>
<div class="wrap" id="anlist"></div>
</section>

<section id="sups" hidden>
<button class="go" id="openSup">Add supplier</button>
<dialog id="spdlg">
<div style="display:flex;justify-content:space-between;align-items:center"><h2 style="margin:0">Add supplier</h2><button class="x" id="closeSup" type="button">Close</button></div>
<div id="spstat" class="msg" role="status"></div>
<label>Supplier name<input id="supadd" autocomplete="off"></label>
<button class="go" id="addSup">Save supplier</button>
</dialog>
<div id="suplist"></div>
</section>
<section id="usr" hidden>
<div class="msg">People with no role assigned get no access until you give them a role here. Administrators always have full access. Create and edit roles on the Roles page.</div>
<h2>Accounts</h2>
<div class="msg">Create a sign-in for each member of staff and choose their role. You can change roles later in the list further down.</div>
<button class="go" id="openAcc" type="button" style="width:auto">Create staff account</button>
<div class="wrap" id="acclist"></div>
<dialog id="accdlg">
<div style="display:flex;justify-content:space-between;align-items:center"><h2 style="margin:0">Create staff account</h2><button class="x" id="closeAcc" type="button">Close</button></div>
<div id="accstat" class="msg" role="status"></div>
<label>Full name *<input id="accname" autocomplete="off"></label>
<label>Email *<input id="accemail" type="email" autocomplete="off"></label>
<label>Password (at least 8 characters) *<input id="accpw" type="password" autocomplete="new-password"></label>
<label>Role *<select id="accrole"></select></label>
<button class="go" id="saveAcc" type="button">Create account</button>
</dialog>
<dialog id="pwdlg">
<div style="display:flex;justify-content:space-between;align-items:center"><h2 style="margin:0" id="pwttl">Set a new password</h2><button class="x" id="closePw" type="button">Close</button></div>
<div id="pwstat" class="msg" role="status"></div>
<label>New password (at least 8 characters) *<input id="pwnew" type="password" autocomplete="new-password"></label>
<button class="go" id="savePw" type="button">Save password</button>
</dialog>
<h2>Roles of people who have signed in</h2>
<button class="go" id="openUs">Add user</button>
<dialog id="usdlg">
<div style="display:flex;justify-content:space-between;align-items:center"><h2 style="margin:0">Add user</h2><button class="x" id="closeUs" type="button">Close</button></div>
<div id="usstat" class="msg" role="status"></div>
<label>Search by name *<input id="usq" autocomplete="off" placeholder="Type a name to search"></label>
<div id="usres"></div>
<div id="uspick" class="msg">No one chosen yet.</div>
<label>Role *<select id="usrole"></select></label>
<button class="go" id="saveUs">Add user</button>
</dialog>
<div class="wrap" id="uslist"></div>
</section>

<section id="rol" hidden>
<div class="msg">A role says which pages a person can see and add records on, and whether they can edit and remove records. Assign roles to people on the Users page.</div>
<button class="go" id="openRl">Add role</button>
<div class="wrap" id="rllist"></div>
<dialog id="rldlg">
<div style="display:flex;justify-content:space-between;align-items:center"><h2 id="rlttl" style="margin:0">Add role</h2><button class="x" id="closeRl" type="button">Close</button></div>
<div id="rlstat" class="msg" role="status"></div>
<label>Role name *<input id="rlname" autocomplete="off"></label>
<div class="msg">For each page choose: no access, view only, or view and add records.</div>
<div id="rlgrid"></div>
<label style="display:flex;gap:8px;align-items:center"><input type="checkbox" id="rlmanage" style="width:auto;margin:0"> Can also edit and remove records</label>
<div class="msg">Price lists people with this role may sell with:</div>
<div id="rlpls" style="max-height:200px;overflow:auto;border:1px solid var(--ln);border-radius:8px;padding:4px 8px;margin-bottom:8px"></div>
<div class="msg">Changing prices and the cost split in profit and loss always needs an administrator.</div>
<button class="go" id="saveRl">Save role</button>
</dialog>
</section>
<details class="crfloat" id="crfloat" open hidden><summary title="Cold room balances"><svg class="crfi" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M12 2v20M4.9 7l14.2 10M4.9 17L19.1 7M9 4l3 2 3-2M9 20l3-2 3 2"/></svg><span class="crft">Cold room balances</span></summary><div id="crfbody"></div></details>
</main>
</div>

@endverbatim
<script>
window.BUTCHERY = {{ \Illuminate\Support\Js::from([
    'user' => ['id' => (string) $user->id, 'name' => $user->name, 'isAdmin' => (bool) $user->is_admin],
    'csrf' => csrf_token(),
    'locale' => app()->getLocale(),
    'brand' => $brand,
    'locales' => config('app.locales'),
    // lang/<locale>.json with an administrator's changes: the same text the server and the Android app use.
    'i18n' => (object) app(\App\Support\Translations::class)->dictionary(app()->getLocale()),
]) }};
</script>
<script src="{{ asset('js/butchery-i18n.js') }}?v={{ filemtime(public_path('js/butchery-i18n.js')) }}"></script>
<script src="{{ asset('js/butchery-shim.js') }}?v={{ filemtime(public_path('js/butchery-shim.js')) }}"></script>
<script src="{{ asset('js/butchery-app.js') }}?v={{ filemtime(public_path('js/butchery-app.js')) }}"></script>
<script src="{{ asset('js/butchery-accounts.js') }}?v={{ filemtime(public_path('js/butchery-accounts.js')) }}"></script>
</body>
</html>
