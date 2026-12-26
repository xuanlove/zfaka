layui.define(['layer', 'form', 'laytpl', 'element'], function(exports){
	var $ = layui.jquery;
	var layer = layui.layer;
	var laytpl = layui.laytpl;
	var element = layui.element;
	var form = layui.form;
	var device = layui.device();
	var buying = false;

	function escapeHtml(str) {
		if (str === null || str === undefined) return '';
		return String(str)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;')
			.replace(/'/g, '&#39;');
	}

	function safeUrl(url, allowDataImage) {
		if (typeof url !== 'string') return '';
		var s = url.replace(/^\s+|\s+$/g, '');
		if (!s || /[\x00-\x1f\x7f]/.test(s) || s.indexOf('\\') !== -1) return '';
		if (allowDataImage && /^data:image\/(png|jpeg|gif);base64,[a-zA-Z0-9+/=]+$/i.test(s)) return s;
		if (/^https?:\/\//i.test(s)) return s;
		if (s.charAt(0) === '/' && s.charAt(1) !== '/') return s;
		return '';
	}

	//手机适配调整
	if(device.weixin || device.android || device.ios){
		$(".productname").addClass("layui-form-text");
		$(".layui-input-inline").attr("class", "layui-input-block");
	}

	function changeTwoDecimal_f(x) {
		var f_x = parseFloat(x);
		if (isNaN(f_x)) {
			return '0.00';
		}
		f_x = Math.round(f_x * 100) / 100;
		var s_x = f_x.toString();
		var pos_decimal = s_x.indexOf('.');
		if (pos_decimal < 0) {
			pos_decimal = s_x.length;
			s_x += '.';
		}
		while (s_x.length <= pos_decimal + 2) {
			s_x += '0';
		}
		return s_x;
	}

	function hasDynamicAddonContainer() {
		return $('#product_input').length > 0;
	}

	function clearDynamicAddons() {
		if (hasDynamicAddonContainer()) {
			$('#product_input').find('#dynamic_addons').remove();
		}
	}

	function renderDynamicAddons(list) {
		if (!hasDynamicAddonContainer()) {
			return;
		}
		clearDynamicAddons();
		if (!$.isArray(list) || list.length === 0) {
			return;
		}
		var addonsHtml = '<div id="dynamic_addons">';
		for (var i = 0, j = list.length; i < j; i++) {
			addonsHtml += '<div class="layui-form-item"><label class="layui-form-label">' + escapeHtml(list[i]) + '</label><div class="layui-input-block"><input type="text" name="addons[]" class="layui-input" required lay-verify="required" maxlength="1000" placeholder=""></div></div>';
		}
		addonsHtml += '</div>';
		$('#product_input').append(addonsHtml);
	}

	function clearProductInfo() {
		$('#price').val('');
		$('#money').val('');
		$('#qty').val('');
		$('#stockcontrol').val('0');
		$('#number').val('1');
		if ($('#prodcut_description').length) {
			$('#prodcut_description').html('');
		}
		$("#buy").attr("disabled", "disabled");
		clearDynamicAddons();
		window.PIFA = "";
		form.render('select');
		autoHeight();
	}

	function applyProductInfo(res, closeLayerIndex) {
		var data = res.data || {};
		var product = data.product || {};
		$('#price').val(product.price);
		$('#money').val(product.price);
		var stockcontrol = Number(product.stockcontrol);
		var qty = Number(product.qty);
		if(stockcontrol > 0){
			if(qty > 0){
				$('#qty').val(product.qty);
				$("#buy").removeAttr("disabled");
			}else{
				$('#qty').val("库存不足");
				$("#buy").attr("disabled", "disabled");
			}
		}else{
			$('#qty').val("不限量");
			$("#buy").removeAttr("disabled");
		}
		$('#stockcontrol').val(stockcontrol);
		var str = Number(product.auto) > 0
			? '<p><span class="layui-badge layui-bg-green">自动发货</span></p>'
			: '<p><span class="layui-badge layui-bg-black">手工发货</span></p>';
		if ($('#prodcut_description').length) {
			$('#prodcut_description').html(str + (product.description || ''));
		}
		if (data.pifa !== undefined && data.pifa !== null && data.pifa !== '') {
			window.PIFA = data.pifa;
		} else {
			window.PIFA = "";
		}
		renderDynamicAddons(data.addons);
		$('#number').val('1');
		if ($('#prodcut_num').length) {
			$('#prodcut_num').height('auto');
		}
		form.render();
		autoHeight();
		if (closeLayerIndex !== undefined && closeLayerIndex !== null) {
			layer.close(closeLayerIndex);
		}
	}

	function requestProductList(tid, grouppassword, elem, closeLayerIndex, onFailReset) {
		$.ajax({
			url: '/product/get/proudctlist',
			type: 'POST',
			dataType: 'json',
			data: {'tid': tid, 'password': grouppassword || '', 'csrf_token': TOKEN},
			success: function (res) {
				if (res.code == '1') {
					var html = '<option value="0">请选择</option>';
					var list = (res.data && $.isArray(res.data.products)) ? res.data.products : [];
					for (var i = 0, j = list.length; i < j; i++) {
						var pid = parseInt(list[i].id, 10);
						if (isNaN(pid)) continue;
						var mypassword = list[i].password;
						var type = (mypassword !== undefined && mypassword !== null && String(mypassword).length > 0) ? 1 : 0;
						html += '<option value="' + pid + '" data-type="' + type + '">' + escapeHtml(list[i].name) + '</option>';
					}
					$('#productlist').html(html);
					$('#price').val('');
					$('#money').val('');
					$('#qty').val('');
					$('#stockcontrol').val('0');
					$('#number').val('1');
					if ($('#prodcut_description').length) {
						$('#prodcut_description').html('');
					}
					$("#buy").attr("disabled", "disabled");
					clearDynamicAddons();
					window.PIFA = "";
					form.render('select');
					autoHeight();
					if (closeLayerIndex !== undefined && closeLayerIndex !== null) {
						layer.close(closeLayerIndex);
					}
				} else {
					layer.msg(res.msg || '获取商品失败', {icon: 2, time: 5000});
					if (onFailReset) {
						if (elem) $(elem).val('');
						$('#productlist').html('<option value="0">请选择</option>');
						clearProductInfo();
					}
				}
			},
			error: function(){
				layer.msg('服务器连接失败，请稍后重试', {icon: 2, time: 5000});
			}
		});
	}

	function requestProductInfo(pid, productpassword, closeLayerIndex, elem) {
		var postData = {'pid': pid, 'csrf_token': TOKEN};
		if (productpassword) {
			postData.password = productpassword;
		}
		$.ajax({
			url: '/product/get/proudctinfo',
			type: 'POST',
			dataType: 'json',
			data: postData,
			success: function (res) {
				if (res.code == '1') {
					applyProductInfo(res, closeLayerIndex);
				} else {
					layer.msg(res.msg || '获取商品信息失败', {icon: 2, time: 5000});
					if (elem) {
						$(elem).val('0');
						clearProductInfo();
					}
				}
			},
			error: function(){
				layer.msg('服务器连接失败，请稍后重试', {icon: 2, time: 5000});
			}
		});
	}

	//订单金额
	$("#number").on('input', function(){
		var stockcontrol = Number($('#stockcontrol').val());
		var qty = Number($('#qty').val());
		var number_value = $('#number').val();
		var number = Number(number_value);

		if(number_value === '' || isNaN(number)){
			return;
		}
		if(number < 1){
			number = 1;
			$('#number').val(1);
		}
		if(stockcontrol > 0 && qty > 0 && number > qty){
			$('#number').val(qty);
			number = qty;
		}
		var limitorderqty = parseInt($('#limitorderqty').val(), 10) || 0;
		if(limitorderqty > 0 && number > limitorderqty){
			$('#number').val(limitorderqty);
			number = limitorderqty;
		}
		var price = parseFloat($('#price').val()) || 0;
		var money = price * number;
		if(window.PIFA && typeof window.PIFA !== 'string' && window.PIFA.length){
			for (var i = 0, j = window.PIFA.length; i < j; i++) {
				if(number >= Number(window.PIFA[i].qty)){
					money = money * Number(window.PIFA[i].discount);
					break;
				}
			}
		}
		$('#money').val(changeTwoDecimal_f(money));
	});

	form.verify({
		numberCheck: function(value){
			var qty = Number($('#qty').val());
			var number = parseInt(value, 10);
			var stockcontrol = Number($('#stockcontrol').val());
			var limitorderqty = parseInt($('#limitorderqty').val(), 10) || 0;
			if(isNaN(number) || number < 1){
				return '请输入有效的购买数量';
			}
			if(stockcontrol > 0 && number > qty){
				return '下单数量超出库存';
			}
			if(limitorderqty > 0 && number > limitorderqty){
				return '下单数量超限';
			}
		},
		chapwd: function(value){
			if(!value || !String(value).replace(/^\s+|\s+$/g, '')){
				return '请输入查询密码';
			}
			if(String(value).length > 50){
				return '查询密码最长50个字符';
			}
			if(!/^[a-zA-Z0-9_\u4e00-\u9fa5\s·]+$/.test(value)){
				return '查询密码仅允许中文、字母、数字、下划线、空格或·';
			}
		}
	});

	function buyNumCheck(){
		var qty = Number($('#qty').val());
		var number = parseInt($('#number').val(), 10);
		var stockcontrol = Number($('#stockcontrol').val());
		var limitorderqty = parseInt($('#limitorderqty').val(), 10) || 0;
		if(isNaN(number) || number < 1){
			return false;
		}
		if(stockcontrol > 0 && number > qty){
			return false;
		}
		if(limitorderqty > 0 && number > limitorderqty){
			return false;
		}
		return true;
	}

	form.on('select(typeid)', function(data){
		if (data.value == 0 || data.value === '') return;
		var tid = parseInt(data.value, 10);
		if (isNaN(tid) || tid <= 0) return;
		var ispassword = parseInt($(data.elem).find('option:selected').data('type'), 10) || 0;
		if(ispassword > 0){
			var html = '<div style="padding: 50px; line-height: 22px; background-color: #393D49; color: #fff; font-weight: 300;"><div class="layui-input-inline"><input type="password" id="grouppassword" name="grouppassword" lay-verify="required" placeholder="请输入密码" autocomplete="off" class="layui-input"> </div></div>';
			var groupLayerIndex = layer.open({
				type: 1
				,title: false
				,closeBtn: true
				,area: '300px;'
				,shade: 0.8
				,id: 'group_password'
				,btn: ['提交', '放弃']
				,btnAlign: 'c'
				,moveType: 1
				,content: html
				,yes: function(){
					var grouppassword = $("#grouppassword").val();
					if(grouppassword.length > 0){
						requestProductList(tid, grouppassword, data.elem, groupLayerIndex, true);
					}else{
						layer.msg("请输入密码", {icon: 2, time: 5000});
					}
					return false;
				}
				,btn2: function(){
					$(data.elem).val('');
					$('#productlist').html('<option value="0">请选择</option>');
					clearProductInfo();
				}
				,cancel: function(){
					$(data.elem).val('');
					$('#productlist').html('<option value="0">请选择</option>');
					clearProductInfo();
				}
			});
		}else{
			requestProductList(tid, '', data.elem, null, true);
		}
	});

	form.on('select(productlist)', function(data){
		if (data.value == 0 || data.value === '') return;
		var pid = parseInt(data.value, 10);
		if (isNaN(pid) || pid <= 0) return;
		var ispassword = parseInt($(data.elem).find('option:selected').data('type'), 10) || 0;
		if(ispassword > 0){
			var html = '<div style="padding: 50px; line-height: 22px; background-color: #393D49; color: #fff; font-weight: 300;"><div class="layui-input-inline"><input type="password" id="productpassword" name="productpassword" lay-verify="required" placeholder="请输入密码" autocomplete="off" class="layui-input"> </div></div>';
			var productLayerIndex = layer.open({
				type: 1
				,title: false
				,closeBtn: true
				,area: '300px;'
				,shade: 0.8
				,id: 'product_password'
				,btn: ['提交', '放弃']
				,btnAlign: 'c'
				,moveType: 1
				,content: html
				,yes: function(){
					var productpassword = $("#productpassword").val();
					if(productpassword.length > 0){
						requestProductInfo(pid, productpassword, productLayerIndex, data.elem);
					}else{
						layer.msg("请输入密码", {icon: 2, time: 5000});
					}
					return false;
				}
				,btn2: function(){
					$(data.elem).val('0');
					clearProductInfo();
				}
				,cancel: function(){
					$(data.elem).val('0');
					clearProductInfo();
				}
			});
		}else{
			requestProductInfo(pid, '', null, data.elem);
		}
	});

	form.on('submit(buy)', function(data){
		if (buying) {
			return false;
		}
		data.field.csrf_token = TOKEN;
		if(!buyNumCheck()){
			layer.msg("下单数量超限或超出库存", {icon: 2, time: 5000});
			return false;
		}
		buying = true;
		var i = layer.load(2, {shade: [0.5, '#fff']});
		$.ajax({
			url: '/product/order/buy/',
			type: 'POST',
			dataType: 'json',
			data: data.field
		})
		.done(function(res) {
			if (res.code == '1') {
				var oid = (res.data && res.data.oid) ? String(res.data.oid) : '';
				if(oid.length > 0){
					location.href = '/product/order/pay/?oid=' + encodeURIComponent(oid);
				}else{
					layer.msg("订单异常", {icon: 2, time: 5000});
				}
			} else {
				layer.msg(res.msg || '下单失败', {icon: 2, time: 5000});
			}
		})
		.fail(function() {
			layer.msg('服务器连接失败，请联系管理员', {icon: 2, time: 5000});
		})
		.always(function() {
			buying = false;
			layer.close(i);
		});
		return false;
	});

	//左右框高度
	function autoHeight(){
		if (!$('#prodcut_num').length || !$('#prodcut_description').length) {
			return;
		}
		var leftHeight = parseInt($('#prodcut_num').height(), 10);
		var rightHeight = parseInt($('#prodcut_description').height(), 10);
		if (isNaN(leftHeight) || isNaN(rightHeight)) {
			return;
		}
		if (leftHeight > rightHeight) {
			$('#prodcut_description').height(leftHeight);
		} else {
			$('#prodcut_num').height(rightHeight);
		}
	}
	autoHeight();

	//首页广告弹窗（管理员配置的广告位保持原样）
	var layeradEl = $("#layerad");
	if (layeradEl.length) {
		var layerad = layeradEl.html();
		if (typeof(layerad) != "undefined" && layerad.length > 0) {
			layer.open({
				type: 1
				,title: false
				,closeBtn: false
				,area: '300px;'
				,shade: 0.8
				,id: 'zlkbAD'
				,btn: ['关闭']
				,btnAlign: 'c'
				,moveType: 1
				,content: '<div style="padding: 50px; line-height: 22px; background-color: #393D49; color: #fff; font-weight: 300;">' + layerad + '</div>'
			});
		}
	}

	//密码商品详情页
	if(typeof window.PASSWORD_PRODUCT != "undefined" && Number(window.PASSWORD_PRODUCT) > 0){
		var pwdHtml = '<div style="padding: 50px; line-height: 22px; background-color: #393D49; color: #fff; font-weight: 300;"><div class="layui-input-inline"><input type="password" id="productpassword" name="productpassword" lay-verify="required" placeholder="请输入密码" autocomplete="off" class="layui-input"> </div></div>';
		var detailPwdLayerIndex = layer.open({
			type: 1
			,title: false
			,closeBtn: true
			,area: '300px;'
			,shade: 0.8
			,id: 'product_password'
			,btn: ['提交', '放弃']
			,btnAlign: 'c'
			,moveType: 1
			,content: pwdHtml
			,yes: function(){
				var pid = $("#pid").val();
				var productpassword = $("#productpassword").val();
				if(productpassword.length > 0){
					requestProductInfo(pid, productpassword, detailPwdLayerIndex, null);
				}else{
					layer.msg("请输入密码", {icon: 2, time: 5000});
				}
				return false;
			}
			,btn2: function(){
				location.href = '/product/';
			}
			,cancel: function(){
				location.href = '/product/';
			}
		});
	}

	//查询批发优惠
	$('#view-youhui').on('click', function(event) {
		event.preventDefault();
		var tplEl = document.getElementById('youhui_tpl');
		if (!tplEl) {
			return;
		}
		var getTpl = tplEl.innerHTML;
		var youhui_html = "";
		laytpl(getTpl).render(window.PIFA || [], function(html){
			youhui_html = html;
		});
		layer.open({
			type: 1
			,title: false
			,closeBtn: true
			,offset: "auto"
			,id: 'layerYouhuiAuto'
			,content: youhui_html
			,shade: 0
			,btn: ['关闭']
			,btnAlign: 'c'
		});
	});
	exports('product', null);
});
