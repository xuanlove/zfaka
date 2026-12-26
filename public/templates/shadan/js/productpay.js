layui.define(['layer', 'form'], function(exports){
	var $ = layui.jquery;
	var layer = layui.layer;
	var device = layui.device();
	var oid = $("#oid").val();
	var t = null;
	var myTimer = null;
	var jumpTimer = null;
	var subjumpTimer = null;
	var queryRadio = 1;
	var lodding = null;
	var payRequesting = false;
	var queryRequesting = false;
	var failCount = 0;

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

	function clearPayTimers() {
		if (myTimer) {
			clearInterval(myTimer);
			myTimer = null;
		}
		if (jumpTimer) {
			clearTimeout(jumpTimer);
			jumpTimer = null;
		}
		if (subjumpTimer) {
			clearTimeout(subjumpTimer);
			subjumpTimer = null;
		}
	}

	$('.orderpaymethod').on('click', function(event) {
		event.preventDefault();
		if (payRequesting) {
			return;
		}
		var rawPaymethod = $(this).attr("data-type");
		var paymethod = String(rawPaymethod || '').replace(/[^a-zA-Z0-9_-]/g, '');
		if (!paymethod) {
			return;
		}
		payRequesting = true;
		$.ajax({
			type: "POST",
			dataType: "json",
			url: "/product/order/payajax",
			data: {"csrf_token": TOKEN, 'paymethod': paymethod, 'oid': oid},
			beforeSend: function () {
				lodding = layer.load();
			},
			complete: function () {
				payRequesting = false;
				layer.close(lodding);
			},
			success: function(res) {
				if (res.code == 1 && res.data) {
					clearPayTimers();
					clearTimeout(t);
					queryRadio = 1;
					failCount = 0;

					var payname = escapeHtml(res.data.payname);
					var money = escapeHtml(res.data.money);
					var overtime = parseInt(res.data.overtime, 10) || 0;
					var overtimeHtml = '<div id="time-item_' + paymethod + '" class="time-item"><strong id="hour_show_' + paymethod + '">0时</strong><strong id="minute_show_' + paymethod + '">05分</strong><strong id="second_show_' + paymethod + '">00秒</strong>';

					if (Number(res.data.type) > 0) {
						var jumpUrl = safeUrl(res.data.url);
						if (!jumpUrl) {
							layer.msg('支付跳转地址无效', {icon: 2, time: 5000});
							return;
						}
						var html = '<h1 class="mod-title"><span class="ico_log ico-' + paymethod + '"></span></h1><div class="mod-content" style="text-align: center;"><img id="pay_qrcode_' + paymethod + '" src="/res/images/pay/load.gif" alt="' + payname + '" width="230" height="230">';
						html += '<div class="money-item">支付金额：<strong>' + money + '</strong></div>';
						if (overtime > 0) {
							html += overtimeHtml + '<hr><p>即将跳转至' + payname + '进行支付</p><p>支付完请手工刷新此页面</p></div></div>';
						} else {
							html += '<div id="time-item" class="time-item"><hr><p>即将跳转至' + payname + '进行支付</p><p>支付完请手工刷新此页面</p></div></div>';
						}
						layer.open({
							type: 1
							,title: false
							,closeBtn: true
							,area: '300px;'
							,shade: 0.8
							,id: 'LAY_layuipro'
							,btn: ['点击跳转', '放弃支付']
							,btnAlign: 'c'
							,moveType: 1
							,content: html
							,success: function(layero){
								var btn = layero.find('.layui-layer-btn');
								btn.find('.layui-layer-btn0').attr({
									href: jumpUrl
									,target: '_blank'
									,rel: 'noopener noreferrer'
								});
								if (overtime > 0) {
									timer(overtime, paymethod);
								}
							}
							,yes: function(index){
								layer.close(index);
								location.href = jumpUrl;
								return false;
							}
							,btn2: function(){
								queryRadio = 0;
							}
							,end: function(){
								queryRadio = 0;
								clearPayTimers();
								clearTimeout(t);
							}
						});
						//3秒后自动跳转（弹窗关闭后定时器会被清理）
						jumpTimer = setTimeout(function(){
							if (queryRadio > 0) {
								location.href = jumpUrl;
							}
						}, 3000);
					} else {
						var qrUrl = safeUrl(String(res.data.qr || ''), true) || '/res/images/pay/load.gif';
						var qrAttr = escapeHtml(qrUrl);
						var subjumpUrl = safeUrl(String(res.data.subjumpurl || ''));
						var hasSubjump = (Number(res.data.subjump) > 0 && subjumpUrl !== '');
						var subjumpAttr = hasSubjump ? escapeHtml(subjumpUrl) : '';
						var qrImgHtml = '<img id="pay_qrcode_' + paymethod + '" src="' + qrAttr + '" alt="' + payname + '" width="230" height="230">';

						var html2 = '<h1 class="mod-title"><span class="ico_log ico-' + paymethod + '"></span></h1><div class="mod-content" style="text-align: center;">';
						if (hasSubjump) {
							html2 += '<a href="' + subjumpAttr + '" target="_blank" rel="noopener noreferrer">' + qrImgHtml + '</a>';
						} else {
							html2 += qrImgHtml;
						}
						html2 += '<div class="money-item">订单金额：<strong>' + money + '</strong></div>';
						if (overtime > 0) {
							html2 += overtimeHtml + '<hr><p>请使用手机' + payname + '扫一扫</p><p>扫描二维码完成支付</p></div></div>';
						} else {
							html2 += '<div id="time-item" class="time-item"><hr><p>请使用手机' + payname + '扫一扫</p><p>扫描二维码完成支付</p></div></div>';
						}

						layer.open({
							type: 1
							,title: false
							,offset: 'auto'
							,id: 'layerPayone'
							,content: html2
							,shade: 0.8
							,success: function(){
								if (overtime > 0) {
									timer(overtime, paymethod);
								}
							}
							,end: function(){
								queryRadio = 0;
								clearPayTimers();
								clearTimeout(t);
							}
						});

						if (hasSubjump && (device.android || device.ios) && !device.weixin) {
							subjumpTimer = setTimeout(function(){
								if (queryRadio > 0) {
									window.location.href = subjumpUrl;
								}
							}, 2000);
						}
					}
					queryPay();
				} else {
					layer.msg(res.msg || '支付请求失败', {icon: 2, time: 5000});
				}
			},
			error: function() {
				layer.msg('支付请求网络异常，请稍后重试', {icon: 2, time: 5000});
			}
		});
	});

	// 检查是否支付完成
	function queryPay() {
		if (queryRequesting || queryRadio <= 0) {
			return;
		}
		queryRequesting = true;
		$.ajax({
			type: "POST",
			dataType: "json",
			url: "/product/query/pay",
			timeout: 10000,
			data: {"csrf_token": TOKEN, 'oid': oid},
			success: function (res) {
				queryRequesting = false;
				clearTimeout(t);
				var code = Number(res.code);
				if (code === 1) {
					queryRadio = 0;
					clearPayTimers();
					layer.closeAll();
					var orderid = (res.data && res.data.orderid) ? String(res.data.orderid) : '';
					location.href = '/product/query/?zlkbmethod=auto&orderid=' + encodeURIComponent(orderid);
				} else if (code === 1003) {
					failCount = 0;
					if (queryRadio > 0) {
						t = setTimeout(queryPay, 3000);
					}
				} else if (code === 1001 || code === 1002) {
					queryRadio = 0;
					layer.msg(res.msg || '订单支付状态异常，请刷新页面确认', {icon: 2, time: 5000});
				} else {
					handleQueryFail(res && res.msg);
				}
			},
			error: function () {
				queryRequesting = false;
				clearTimeout(t);
				handleQueryFail();
			}
		});
	}

	function handleQueryFail(msg) {
		failCount++;
		if (failCount > 40) {
			queryRadio = 0;
			layer.msg(msg || '支付状态查询多次失败，请暂停后手动刷新页面确认支付结果', {icon: 2, time: 10000});
			return;
		}
		if (queryRadio > 0) {
			t = setTimeout(queryPay, 3000);
		}
	}

	function timer(intDiff, paymethod) {
		if (myTimer) {
			clearInterval(myTimer);
			myTimer = null;
		}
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
			$('#hour_show_' + paymethod).text(hour + '时');
			$('#minute_show_' + paymethod).text(minute + '分');
			$('#second_show_' + paymethod).text(second + '秒');
			if (hour <= 0 && minute <= 0 && second <= 0) {
				$('#pay_qrcode_' + paymethod).attr("src", '/res/images/pay/overtime.png');
				$('#pay_qrcode_' + paymethod).attr("alt", '二维码失效');
				$('#time-item_' + paymethod).html("");
				if (myTimer) {
					clearInterval(myTimer);
					myTimer = null;
				}
				queryRadio = 0;
				clearTimeout(t);
			}
			intDiff--;
		}, 1000);
	}

	$("#query-pane").on("click", ".view_kami", function(event){
		event.preventDefault();
		var orderid = $(this).attr("data-orderid");
		if (!orderid) {
			return;
		}
		$.ajax({
			type: "POST",
			dataType: "json",
			url: "/product/query/kami",
			data: {"csrf_token": TOKEN, 'orderid': orderid},
			beforeSend: function () {
				lodding = layer.load();
			},
			complete: function () {
				layer.close(lodding);
			},
			success: function(res) {
				if (res.code == 1) {
					var html = "";
					var list = $.isArray(res.data) ? res.data : [];
					if (list.length === 0) {
						html = '<p style="margin:6px 0;">暂无卡密</p>';
					} else {
						for (var i = 0, j = list.length; i < j; i++) {
							html += '<p style="margin:6px 0;">' + escapeHtml(list[i]) + '</p>';
						}
					}
					var clipboard = null;
					layer.open({
						type: 1
						,title: '提取卡密'
						,offset: 'auto'
						,id: 'layerKamiDialog'
						,content: '<div style="padding: 20px 24px; max-width: 560px; box-sizing: border-box;"><div id="kami-copy-box" style="text-align:left;word-break:break-all">' + html + '</div></div>'
						,btn: ['复制卡密', '关闭']
						,btnAlign: 'c'
						,shade: 0.3
						,success: function(layero){
							if (typeof ClipboardJS !== 'undefined') {
								var btnEl = layero.find('.layui-layer-btn0')[0];
								if (btnEl && document.getElementById('kami-copy-box')) {
									clipboard = new ClipboardJS(btnEl, {
										target: function() {
											return document.getElementById('kami-copy-box');
										}
									});
									clipboard.on('success', function(e) {
										layer.msg("复制成功", {icon: 1, time: 2000});
										e.clearSelection();
									});
									clipboard.on('error', function() {
										layer.msg("复制失败，请手动选择复制", {icon: 2, time: 3000});
									});
								}
							}
						}
						,yes: function(){
							if (typeof ClipboardJS === 'undefined') {
								var box = document.getElementById('kami-copy-box');
								if (box && window.getSelection && document.createRange) {
									var range = document.createRange();
									range.selectNodeContents(box);
									var sel = window.getSelection();
									sel.removeAllRanges();
									sel.addRange(range);
								}
							}
							return false;
						}
						,end: function(){
							if (clipboard) {
								clipboard.destroy();
								clipboard = null;
							}
						}
					});
				} else {
					layer.msg(res.msg || '提取卡密失败', {icon: 2, time: 5000});
				}
			},
			error: function() {
				layer.msg('服务器连接失败，请稍后重试', {icon: 2, time: 5000});
			}
		});
	});
	exports('productpay', null);
});
