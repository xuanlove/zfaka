layui.define(['layer', 'form', 'laytpl', 'element'], function(exports){
	var $ = layui.jquery;
	var layer = layui.layer;
	var laytpl = layui.laytpl;
	var element = layui.element;
	var form = layui.form;
	var device = layui.device();
	var currentStockQty = parseInt($('#qty').val(), 10);
	if (isNaN(currentStockQty)) currentStockQty = 0;

	function escapeHtml(str) {
		if (str === null || str === undefined) return '';
		return String(str).replace(/[&<>"']/g, function(c){
			return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];
		});
	}

	//手机适配调整
	if (device.weixin || device.android || device.ios) {
		$(".productname").addClass("layui-form-text");
		$(".layui-input-inline").attr("class", "layui-input-block");
	}

	function isNotANumber(inputData) {
		return parseFloat(inputData).toString() !== "NaN";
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

	function checkNumberRule() {
		var stockcontrol = parseInt($('#stockcontrol').val(), 10) || 0;
		var number = parseInt($('#number').val(), 10);
		var limitorderqty = parseInt($('#limitorderqty').val(), 10);
		if (isNaN(number) || number < 1) {
			return '购买数量必须大于0';
		}
		if (stockcontrol > 0 && number > currentStockQty) {
			return '下单数量超出库存';
		}
		if (!isNaN(limitorderqty) && limitorderqty > 0 && number > limitorderqty) {
			return '下单数量超限';
		}
		return '';
	}

	$("#number").on('input', function() {
		var stockcontrol = Number($('#stockcontrol').val());
		var number_value = $('#number').val();
		var number = Number(number_value);

		if (isNotANumber(number_value)) {
			if (number < 1) {
				number = 1;
				$('#number').val(1);
			}
		}

		if (stockcontrol > 0 && currentStockQty > 0 && number > currentStockQty) {
			$('#number').val(currentStockQty);
			number = currentStockQty;
		}
		var price = parseFloat($('#price').val()) || 0;
		var money = price * number;
		if (typeof PIFA !== 'undefined' && $.isArray(PIFA)) {
			for (var i = 0, j = PIFA.length; i < j; i++) {
				var myqty = parseFloat(PIFA[i].qty);
				if (number >= myqty) {
					money = money * parseFloat(PIFA[i].discount);
					break;
				}
			}
		}
		money = changeTwoDecimal_f(money);
		$('#money').val(money);
	});

	form.verify({
		numberCheck: function(value) {
			return checkNumberRule();
		},
		chapwd: function(value) {
			if (value.length > 50 || $.trim(value) === '' || !new RegExp("^[a-zA-Z0-9_\u4e00-\u9fa5\\s·]+$").test(value)) {
				return '查询密码需为1-50位中文、字母、数字、下划线、空格或·，且不能为纯空格';
			}
		}
	});

	function autoHeight() {
		if (!$('#prodcut_num').length || !$('#prodcut_description').length) return;
		var leftHeight = parseInt($('#prodcut_num').height(), 10) || 0;
		var rightHeight = parseInt($('#prodcut_description').height(), 10) || 0;
		if (leftHeight > rightHeight) {
			$('#prodcut_description').height(leftHeight);
		} else {
			$('#prodcut_num').height(rightHeight);
		}
	}

	function resetProductSelection(resetCategoryElem) {
		if (resetCategoryElem) {
			$(resetCategoryElem).find("option").eq(0).prop("selected", true);
		}
		if ($('#productlist').length) {
			$('#productlist').html('<option value="0">请选择</option>');
		}
		$('#price').val('');
		$('#qty').val('');
		$('#money').val('');
		$('#number').val('1');
		$('#prodcut_description').html('');
		$("#buy").attr("disabled", "disabled");
		$("#addons").remove();
		currentStockQty = 0;
		form.render('select');
	}

	function buildProductOptions(list) {
		var html = '<option value="0">请选择</option>';
		if ($.isArray(list)) {
			for (var i = 0, j = list.length; i < j; i++) {
				var mypassword = list[i].password || '';
				var type = String(mypassword).length > 0 ? 1 : 0;
				var pid = parseInt(list[i].id, 10) || 0;
				html += '<option value="' + pid + '" data-type="' + type + '">' + escapeHtml(list[i].name) + '</option>';
			}
		}
		return html;
	}

	// 应用商品信息：description 已由后端 renderDescriptionHtml 净化，直接作为 HTML 使用，绝不二次解码。
	// 附加项仅在存在 #product_input 的首页动态容器内渲染；详情页由服务端直出，保持原样避免 addons[] 重复。
	function applyProductInfo(product, pifa, addons) {
		if (!product) return;
		$('#price').val(product.price);
		if (Number(product.stockcontrol) > 0) {
			currentStockQty = parseInt(product.qty, 10) || 0;
		} else {
			currentStockQty = 0;
		}
		$('#stockcontrol').val(product.stockcontrol);
		$('#qty').val(Number(product.stockcontrol) > 0 ? product.qty : '不限量');

		if (Number(product.stockcontrol) > 0 && Number(product.qty) < 1) {
			$("#buy").attr("disabled", "disabled");
		} else {
			$("#buy").removeAttr("disabled");
		}

		var badgeStr = Number(product.auto) > 0
			? '<p><span class="layui-badge layui-bg-green">自动发货</span></p>'
			: '<p><span class="layui-badge layui-bg-black">手工发货</span></p>';
		if ($('#prodcut_description').length) {
			$('#prodcut_description').html(badgeStr + (product.description ? String(product.description) : ''));
		}

		PIFA = pifa || "";

		if ($('#product_input').length) {
			$("#addons").remove();
			var list = $.isArray(addons) ? addons : [];
			if (list.length > 0) {
				var addonsHtml = '<div id="addons">';
				for (var i = 0, j = list.length; i < j; i++) {
					addonsHtml += '<div class="layui-form-item"><label class="layui-form-label">' + escapeHtml(list[i]) + '</label><div class="layui-input-block"><input type="text" name="addons[]" id="addons' + i + '" class="layui-input" required lay-verify="required" placeholder=""></div></div>';
				}
				addonsHtml += '</div>';
				$('#product_input').append(addonsHtml);
			}
			$('#number').val('1');
		}
		$('#prodcut_num').height('auto');
		form.render();
		autoHeight();
	}

	function fetchProductInfo(pid, extraData, layerIndexToClose) {
		var postData = { 'pid': pid, 'csrf_token': TOKEN };
		if (extraData) {
			for (var k in extraData) {
				if (Object.prototype.hasOwnProperty.call(extraData, k)) postData[k] = extraData[k];
			}
		}
		$.ajax({
			url: '/product/get/proudctinfo',
			type: 'POST',
			dataType: 'json',
			data: postData
		}).done(function(res) {
			if (res && res.code == '1') {
				applyProductInfo(res.data.product, res.data.pifa, res.data.addons);
				if (layerIndexToClose !== null && layerIndexToClose !== undefined) {
					layer.close(layerIndexToClose);
				} else if (layerIndexToClose === 'all') {
					layer.closeAll('page');
				}
			} else {
				layer.msg(String(res && res.msg ? res.msg : '获取商品信息失败'), {icon: 2, time: 5000});
			}
		}).fail(function() {
			layer.msg('服务器连接失败，请稍后重试', {icon: 2, time: 5000});
		});
	}

	form.on('select(typeid)', function(data) {
		if (!data.value || parseInt(data.value, 10) <= 0) return;
		var ispassword = $(data.elem).find('option:selected').data('type');
		if (Number(ispassword) > 0) {
			var html = '<div style="padding: 50px; line-height: 22px; background-color: #393D49; color: #fff; font-weight: 300;"><div class="layui-input-inline"><input type="password" id="grouppassword" name="grouppassword" placeholder="请输入密码" autocomplete="off" class="layui-input"> </div></div>';
			layer.open({
				type: 1,
				title: false,
				closeBtn: true,
				area: '300px;',
				shade: 0.8,
				id: 'group_password',
				btn: ['提交', '放弃'],
				btnAlign: 'c',
				moveType: 1,
				content: html,
				yes: function(index, layero) {
					var grouppassword = layero.find('#grouppassword').val();
					if (grouppassword.length > 0) {
						$.ajax({
							url: '/product/get/proudctlist',
							type: 'POST',
							dataType: 'json',
							data: {'tid': data.value, 'password': grouppassword, 'csrf_token': TOKEN}
						}).done(function(res) {
							if (res && res.code == '1') {
								$('#productlist').html(buildProductOptions(res.data && res.data.products));
								$('#price').val('');
								$('#qty').val('');
								$('#money').val('');
								$('#number').val('1');
								$('#prodcut_description').html('');
								$("#buy").attr("disabled", "disabled");
								$("#addons").remove();
								currentStockQty = 0;
								form.render('select');
								autoHeight();
								layer.close(index);
							} else {
								layer.msg(String(res && res.msg ? res.msg : '验证失败'), {icon: 2, time: 5000});
							}
						}).fail(function() {
							layer.msg('服务器连接失败，请稍后重试', {icon: 2, time: 5000});
						});
					} else {
						layer.msg("请输入密码", {icon: 2, time: 5000});
					}
					return false;
				},
				btn2: function() {
					resetProductSelection(data.elem);
				},
				cancel: function() {
					resetProductSelection(data.elem);
				}
			});
		} else {
			$.ajax({
				url: '/product/get/proudctlist',
				type: 'POST',
				dataType: 'json',
				data: {'tid': data.value, 'csrf_token': TOKEN}
			}).done(function(res) {
				if (res && res.code == '1') {
					$('#productlist').html(buildProductOptions(res.data && res.data.products));
					$('#price').val('');
					$('#qty').val('');
					$('#money').val('');
					$('#number').val('1');
					$('#prodcut_description').html('');
					$("#buy").attr("disabled", "disabled");
					$("#addons").remove();
					currentStockQty = 0;
					form.render('select');
					autoHeight();
				} else {
					layer.msg(String(res && res.msg ? res.msg : '获取商品列表失败'), {icon: 2, time: 5000});
					resetProductSelection(data.elem);
				}
			}).fail(function() {
				layer.msg('服务器连接失败，请稍后重试', {icon: 2, time: 5000});
			});
		}
	});

	form.on('select(productlist)', function(data) {
		if (!data.value || parseInt(data.value, 10) <= 0) return;
		var ispassword = $(data.elem).find('option:selected').data('type');
		if (Number(ispassword) > 0) {
			var html = '<div style="padding: 50px; line-height: 22px; background-color: #393D49; color: #fff; font-weight: 300;"><div class="layui-input-inline"><input type="password" id="productpassword" name="productpassword" placeholder="请输入密码" autocomplete="off" class="layui-input"> </div></div>';
			layer.open({
				type: 1,
				title: false,
				closeBtn: true,
				area: '300px;',
				shade: 0.8,
				id: 'product_password',
				btn: ['提交', '放弃'],
				btnAlign: 'c',
				moveType: 1,
				content: html,
				yes: function(index, layero) {
					var productpassword = layero.find('#productpassword').val();
					if (productpassword.length > 0) {
						fetchProductInfo(data.value, {'password': productpassword}, index);
					} else {
						layer.msg("请输入密码", {icon: 2, time: 5000});
					}
				},
				btn2: function(index) {
					layer.close(index);
					resetProductSelection();
				},
				cancel: function(index) {
					resetProductSelection();
				}
			});
		} else {
			fetchProductInfo(data.value, null, null);
		}
	});

	form.on('submit(buy)', function(data) {
		data.field.csrf_token = TOKEN;

		var errMsg = checkNumberRule();
		if (!errMsg) {
			var i = layer.load(2, {shade: [0.5, '#fff']});
			$.ajax({
				url: '/product/order/buy/',
				type: 'POST',
				dataType: 'json',
				data: data.field,
			}).done(function(res) {
				if (res && res.code == '1') {
					var oid = res.data && res.data.oid ? String(res.data.oid) : '';
					if (oid.length > 0) {
						location.href = '/product/order/pay/?oid=' + encodeURIComponent(oid);
					} else {
						layer.msg("订单异常", {icon: 2, time: 5000});
					}
				} else {
					layer.msg(String(res && res.msg ? res.msg : '下单失败'), {icon: 2, time: 5000});
				}
			}).fail(function() {
				layer.msg('服务器连接失败，请联系管理员', {icon: 2, time: 5000});
			}).always(function() {
				layer.close(i);
			});
		} else {
			layer.msg(errMsg, {icon: 2, time: 5000});
		}
		return false;
	});

	autoHeight();

	//首页广告弹窗（管理员配置的 HTML 运营位）
	var layerad = $("#layerad").html();
	if (typeof(layerad) != "undefined" && layerad !== null) {
		if (layerad.length > 0) {
			layer.open({
				type: 1,
				title: false,
				closeBtn: false,
				area: '300px;',
				shade: 0.8,
				id: 'zlkbAD',
				btn: ['关闭'],
				btnAlign: 'c',
				moveType: 1,
				content: '<div style="padding: 50px; line-height: 22px; background-color: #393D49; color: #fff; font-weight: 300;">' + layerad + '</div>'
			});
		}
	}

	//密码商品详情页
	if (typeof(PASSWORD_PRODUCT) != "undefined" && PASSWORD_PRODUCT > 0) {
		var html = '<div style="padding: 50px; line-height: 22px; background-color: #393D49; color: #fff; font-weight: 300;"><div class="layui-input-inline"><input type="password" id="productpassword" name="productpassword" placeholder="请输入密码" autocomplete="off" class="layui-input"> </div></div>';
		layer.open({
			type: 1,
			title: false,
			closeBtn: true,
			area: '300px;',
			shade: 0.8,
			id: 'product_password',
			btn: ['提交', '放弃'],
			btnAlign: 'c',
			moveType: 1,
			content: html,
			yes: function(index, layero) {
				var pid = $("#pid").val();
				var productpassword = layero.find('#productpassword').val();
				if (productpassword.length > 0) {
					fetchProductInfo(pid, {'password': productpassword}, index);
				} else {
					layer.msg("请输入密码", {icon: 2, time: 5000});
				}
			},
			btn2: function() {
				location.href = '/product/';
			},
			cancel: function() {
				location.href = '/product/';
			}
		});
	}

	//查询批发优惠
	$('#view-youhui').on('click', function() {
		var tplEl = document.getElementById('youhui_tpl');
		if (!tplEl) return;
		var pifaList = (typeof PIFA !== 'undefined' && $.isArray(PIFA)) ? PIFA : [];
		var youhui_html = laytpl(tplEl.innerHTML).render(pifaList);
		element.render('query-m-result');

		layer.open({
			type: 1,
			title: false,
			closeBtn: true,
			offset: "auto",
			id: 'layerYouhuiAuto',
			content: youhui_html,
			shade: 0,
			yes: function(index) {
				layer.close(index);
			}
		});
	});
	exports('product', null);
});
