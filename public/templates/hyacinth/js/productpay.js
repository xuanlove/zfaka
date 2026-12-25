layui.define(['layer', 'form'], function(exports){
	var $ = layui.jquery;
	var layer = layui.layer;
	var device = layui.device();
	var oid = $("#oid").val();
	var t = '';
	var myTimer = null;
	var jumpTimer = null;
	var queryRadio = 1;
	var lodding;
	var queryFailCount = 0;
	var inFlight = false;

	function escapeHtml(str) {
		if (str === null || str === undefined) return '';
		return String(str).replace(/[&<>"']/g, function(c){
			return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];
		});
	}
	function safeUrl(url, allowDataImg) {
		if (typeof url !== 'string') return '';
		url = url.trim();
		if (allowDataImg && /^data:image\/(png|jpeg|gif|jpg);base64,/i.test(url)) return url;
		if (/^(\/(?!\/)|https?:\/\/)/i.test(url)) return url;
		return '';
	}

	function stopPollingAndTimer() {
		queryRadio = 0;
		clearTimeout(t);
		clearTimeout(jumpTimer);
		if (myTimer !== null) {
			clearInterval(myTimer);
			myTimer = null;
		}
	}

	$('.orderpaymethod').on('click', function(event) {
		event.preventDefault();
		var paymethod = String($(this).attr("data-type") || '');
		var safeMethod = paymethod.replace(/[^a-zA-Z0-9_]/g, '');
		if (!safeMethod) return;
		$.ajax({
			type: "POST",
			dataType: "json",
			url: "/product/order/payajax",
			data: { "csrf_token": TOKEN, 'paymethod': safeMethod, 'oid': oid },
			beforeSend: function () {
				lodding = layer.load();
			},
			complete: function () {
				layer.close(lodding);
			},
			error: function () {
				layer.msg('服务器连接失败，请稍后重试', {icon: 2, time: 3000});
			},
			success: function(res) {
				if (res && res.code == 1 && res.data) {
					stopPollingAndTimer();
					queryRadio = 1;
					queryFailCount = 0;
					var paynameHtml = escapeHtml(res.data.payname);
					var moneyHtml = escapeHtml(res.data.money);
					var html = '';
					if (Number(res.data.type) > 0) {
						var jumpUrl = safeUrl(res.data.url, false);
						if (Number(res.data.overtime) > 0) {
							timer(res.data.overtime, safeMethod);
							html = '<h1 class="mod-title"><span class="ico_log ico-' + safeMethod + '"></span></h1><div class="mod-content" style="text-align: center;"><img id="pay_qrcode_' + safeMethod + '" src="/res/images/pay/load.gif" alt="' + paynameHtml + '" width="230" height="230">';
							html += '<div class="money-item">支付金额：<strong>' + moneyHtml + '</strong></div>';
							html += '<div id="time-item_' + safeMethod + '" class="time-item"><strong id="hour_show_' + safeMethod + '"><s id="h"></s>0时</strong><strong id="minute_show_' + safeMethod + '"><s></s>05分</strong><strong id="second_show_' + safeMethod + '"><s></s>00秒</strong>';
							html += '<hr><p>即将跳转至' + paynameHtml + '进行支付</p><p>支付完请手工刷新此页面</p></div></div>';
						} else {
							html = '<h1 class="mod-title"><span class="ico_log ico-' + safeMethod + '"></span></h1><div class="mod-content" style="text-align: center;"><img id="pay_qrcode" src="/res/images/pay/load.gif" alt="' + paynameHtml + '" width="230" height="230">';
							html += '<div class="money-item">支付金额：<strong>' + moneyHtml + '</strong></div>';
							html += '<div id="time-item" class="time-item"><hr><p>即将跳转至' + paynameHtml + '进行支付</p><p>支付完请手工刷新此页面</p></div></div>';
						}
						layer.open({
							type: 1,
							title: false,
							closeBtn: true,
							area: '300px;',
							shade: 0.8,
							id: 'LAY_layuipro',
							btn: ['点击跳转', '放弃支付'],
							btnAlign: 'c',
							moveType: 1,
							content: html,
							success: function(layero) {
								var btn = layero.find('.layui-layer-btn');
								btn.find('.layui-layer-btn0').attr({
									href: jumpUrl !== '' ? escapeHtml(jumpUrl) : 'javascript:;',
									target: '_blank',
									rel: 'noopener noreferrer'
								});
							},
							yes: function(index) {
								stopPollingAndTimer();
								layer.close(index);
							},
							cancel: function() {
								stopPollingAndTimer();
							}
						});
						if (jumpUrl !== '') {
							jumpTimer = setTimeout(function() {
								if (queryRadio > 0) {
									location.href = jumpUrl;
								}
							}, 3000);
						}
					} else {
						var qrUrl = safeUrl(res.data.qr, true);
						var subjumpUrl = safeUrl(res.data.subjumpurl, false);
						var qrHtml = qrUrl !== '' ? escapeHtml(qrUrl) : '/res/images/pay/load.gif';
						if (Number(res.data.overtime) > 0) {
							timer(res.data.overtime, safeMethod);
							if (Number(res.data.subjump) > 0 && subjumpUrl !== '') {
								html = '<h1 class="mod-title"><span class="ico_log ico-' + safeMethod + '"></span></h1><div class="mod-content" style="text-align: center;"><a href="' + escapeHtml(subjumpUrl) + '" target="_blank" rel="noopener noreferrer"><img id="pay_qrcode_' + safeMethod + '" src="' + qrHtml + '" alt="' + paynameHtml + '" width="230" height="230"></a>';
							} else {
								html = '<h1 class="mod-title"><span class="ico_log ico-' + safeMethod + '"></span></h1><div class="mod-content" style="text-align: center;"><img id="pay_qrcode_' + safeMethod + '" src="' + qrHtml + '" alt="' + paynameHtml + '" width="230" height="230">';
							}
							html += '<div class="money-item">订单金额：<strong>' + moneyHtml + '</strong></div>';
							html += '<div id="time-item_' + safeMethod + '" class="time-item"><strong id="hour_show_' + safeMethod + '"><s id="h"></s>0时</strong><strong id="minute_show_' + safeMethod + '"><s></s>05分</strong><strong id="second_show_' + safeMethod + '"><s></s>00秒</strong>';
							html += '<hr><p>请使用手机' + paynameHtml + '扫一扫</p><p>扫描二维码完成支付</p></div></div>';
						} else {
							if (Number(res.data.subjump) > 0 && subjumpUrl !== '') {
								html = '<h1 class="mod-title"><span class="ico_log ico-' + safeMethod + '"></span></h1><div class="mod-content" style="text-align: center;"><a href="' + escapeHtml(subjumpUrl) + '" target="_blank" rel="noopener noreferrer"><img id="pay_qrcode" src="' + qrHtml + '" alt="' + paynameHtml + '" width="230" height="230"></a>';
							} else {
								html = '<h1 class="mod-title"><span class="ico_log ico-' + safeMethod + '"></span></h1><div class="mod-content" style="text-align: center;"><img id="pay_qrcode" src="' + qrHtml + '" alt="' + paynameHtml + '" width="230" height="230">';
							}
							html += '<div class="money-item">订单金额：<strong>' + moneyHtml + '</strong></div>';
							html += '<div id="time-item" class="time-item"><hr><p>请使用手机' + paynameHtml + '扫一扫</p><p>扫描二维码完成支付</p></div></div>';
						}

						layer.open({
							type: 1,
							title: false,
							offset: 'auto',
							id: 'layerPayone',
							content: html,
							shade: 0.8,
							yes: function(index) {
								stopPollingAndTimer();
								layer.close(index);
							},
							cancel: function() {
								stopPollingAndTimer();
							}
						});

						if (Number(res.data.subjump) > 0 && subjumpUrl !== '' && (device.android || device.ios) && !device.weixin) {
							jumpTimer = setTimeout(function() {
								if (queryRadio > 0) {
									window.location.href = subjumpUrl;
								}
							}, 2000);
						}
					}
					queryPay();
				} else {
					layer.msg(String(res && res.msg ? res.msg : '支付请求失败'), {icon: 2, time: 5000});
				}
				return;
			}
		});
	});

	// 检查是否支付完成：正常未支付(code=1003)继续每 3 秒轮询；明确不可恢复错误或连续失败过多则暂停
	function queryPay() {
		clearTimeout(t);
		if (queryRadio <= 0 || inFlight) return;
		inFlight = true;
		$.ajax({
			type: "POST",
			dataType: "json",
			url: "/product/query/pay",
			timeout: 10000,
			data: {"csrf_token": TOKEN, 'oid': oid},
			success: function (res) {
				inFlight = false;
				if (queryRadio <= 0) return;
				if (res && Number(res.code) === 1) {
					stopPollingAndTimer();
					layer.closeAll();
					location.href = '/product/query/?zlkbmethod=auto&orderid=' + encodeURIComponent(String(res.data && res.data.orderid ? res.data.orderid : ''));
					return;
				}
				var codeNum = res && res.code !== undefined ? Number(res.code) : 0;
				if (codeNum === 1003) {
					queryFailCount = 0;
					if (queryRadio > 0) t = setTimeout(queryPay, 3000);
					return;
				}
				queryFailCount++;
				if (codeNum === 1001 || codeNum === 1002 || queryFailCount > 40) {
					stopPollingAndTimer();
					layer.msg(String(res && res.msg ? res.msg : '支付状态查询失败，请手动刷新页面'), {icon: 2, time: 5000});
					return;
				}
				if (queryRadio > 0) t = setTimeout(queryPay, 3000);
			},
			error: function () {
				inFlight = false;
				if (queryRadio <= 0) return;
				queryFailCount++;
				if (queryFailCount > 40) {
					stopPollingAndTimer();
					layer.msg('网络异常，支付状态查询已暂停，请手动刷新页面', {icon: 2, time: 5000});
					return;
				}
				t = setTimeout(queryPay, 3000);
			}
		});
	}

	function timer(intDiff, paymethod) {
		intDiff = parseInt(intDiff, 10) || 0;
		if (myTimer !== null) clearInterval(myTimer);
		myTimer = window.setInterval(function () {
			var day = 0,
				hour = 0,
				minute = 0,
				second = 0;
			if (intDiff > 0) {
				day = Math.floor(intDiff / (60 * 60 * 24));
				hour = Math.floor(intDiff / (60 * 60)) - (day * 24);
				minute = Math.floor(intDiff / 60) - (day * 24 * 60) - (hour * 60);
				second = Math.floor(intDiff) - (day * 24 * 60 * 60) - (hour * 60 * 60) - (minute * 60);
			}
			if (minute <= 9) minute = '0' + minute;
			if (second <= 9) second = '0' + second;
			$('#hour_show_' + paymethod).html('<s id="h"></s>' + hour + '时');
			$('#minute_show_' + paymethod).html('<s></s>' + minute + '分');
			$('#second_show_' + paymethod).html('<s></s>' + second + '秒');
			if (intDiff <= 0) {
				$('#pay_qrcode_' + paymethod).attr("src", '/res/images/pay/overtime.png');
				$('#pay_qrcode_' + paymethod).attr("alt", '二维码失效');
				$('#time-item_' + paymethod).html("");
				stopPollingAndTimer();
			}
			intDiff--;
		}, 1000);
	}

	$("#query-pane").on("click", ".view_kami", function(event){
		event.preventDefault();
		var $btn = $(this);
		var orderid = $btn.attr("data-orderid");
		if (!orderid) return;
		$btn.attr("disabled", "disabled");
		$.ajax({
			type: "POST",
			dataType: "json",
			url: "/product/query/kami",
			data: { "csrf_token": TOKEN, 'orderid': orderid },
			beforeSend: function () {
				lodding = layer.load();
			},
			complete: function () {
				layer.close(lodding);
				$btn.removeAttr("disabled");
			},
			error: function () {
				layer.msg('服务器连接失败，请稍后重试', {icon: 2, time: 3000});
			},
			success: function(res) {
				if (res && Number(res.code) === 1) {
					var list = $.isArray(res.data) ? res.data : [];
					var html = "";
					for (var i = 0, j = list.length; i < j; i++) {
						html += '<p>' + escapeHtml(list[i]) + '</p>';
					}
					if (html === '') {
						html = '<p>暂无卡密数据</p>';
					}
					var clipboard = null;
					layer.open({
						type: 1,
						title: '提取卡密',
						offset: 'auto',
						id: 'layerDemoauto',
						content: '<div style="text-align: center;padding: 20px;"><div id="kami-copy-box" style="text-align:left;word-break:break-all;max-height:400px;overflow:auto;margin:0 auto;max-width:520px;">' + html + '</div></div>',
						btn: ['复制卡密', '关闭'],
						btnAlign: 'c',
						shade: 0,
						success: function(layero) {
							if (typeof ClipboardJS === 'undefined') {
								layero.find('.layui-layer-btn0').hide();
								return;
							}
							var copyBtn = layero.find('.layui-layer-btn0')[0];
							if (!copyBtn) return;
							clipboard = new ClipboardJS(copyBtn, {
								target: function() {
									return document.getElementById('kami-copy-box');
								}
							});
							clipboard.on('success', function(e) {
								layer.msg('复制成功', {icon: 1, time: 1500});
								if (e.clearSelection) e.clearSelection();
							});
							clipboard.on('error', function() {
								layer.msg('复制失败，请手动选择卡密复制', {icon: 2, time: 2000});
							});
						},
						yes: function() {
							return false;
						},
						end: function() {
							if (clipboard) {
								clipboard.destroy();
								clipboard = null;
							}
						}
					});
				} else {
					layer.msg(String(res && res.msg ? res.msg : '提取卡密失败'), {icon: 2, time: 5000});
				}
				return;
			}
		});
	});
	exports('productpay', null);
});
