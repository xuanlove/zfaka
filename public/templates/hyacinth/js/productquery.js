layui.define(['layer', 'form', 'jquery', 'laytpl', 'element'], function(exports){
	var $ = layui.jquery;
	var layer = layui.layer;
	var form = layui.form;
	var device = layui.device();
	var laytpl = layui.laytpl;
	var element = layui.element;
	var lodding = null;
	var querying = false;

	function createTime(v) {
		var date = new Date();
		date.setTime(parseInt(v, 10) * 1000);
		var y = date.getFullYear();
		var m = date.getMonth() + 1;
		m = m < 10 ? '0' + m : m;
		var d = date.getDate();
		d = d < 10 ? ('0' + d) : d;
		var h = date.getHours();
		h = h < 10 ? ('0' + h) : h;
		var M = date.getMinutes();
		M = M < 10 ? ('0' + M) : M;
		var s = date.getSeconds();
		s = s < 10 ? ('0' + s) : s;
		return y + '-' + m + '-' + d + ' ' + h + ':' + M + ':' + s;
	}
	window.createTime = createTime;

	function escapeHtml(str) {
		if (str === null || str === undefined) return '';
		return String(str)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;')
			.replace(/'/g, '&#39;');
	}

	function refreshCaptcha() {
		if ($('.loadcode').length) {
			$('.loadcode').attr('src', '/Captcha?t=productquery&n=' + Math.random());
			$('#L_vercode').val('');
		}
	}

	function converStatus(data){
		var str = "";
		var s = String(data && data.status !== undefined && data.status !== null ? data.status : '');
		switch(s)
		{
			case '0':
				str = '<span class="layui-badge layui-bg-gray">待付款</span>';
				break;
			case '1':
				str = '<span class="layui-badge layui-bg-blue">待处理</span>';
				break;
			case '2':
				str = '<span class="layui-badge layui-bg-green">已完成</span>';
				str += ' <button class="view_kami layui-btn layui-btn-warm layui-btn-xs" data-orderid="' + escapeHtml(data.orderid) + '">提取卡密</button>';
				break;
			default:
				str = '<span class="layui-badge layui-bg-black">处理失败</span>';
				break;
		}
		return str;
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

	$('.loadcode').on('click', function(event) {
		event.preventDefault();
		refreshCaptcha();
	});

	form.on('submit(query)', function(data){
		if (querying) {
			return false;
		}
		querying = true;
		data.field.csrf_token = TOKEN;
		var i = layer.load(2, {shade: [0.5, '#fff']});
		$.ajax({
			url: '/product/query/ajax/',
			type: 'POST',
			dataType: 'json',
			data: data.field
		})
		.done(function(res) {
			if (res.code == '1') {
				var list = $.isArray(res.data) ? res.data : [];
				if (device.weixin == true || device.android == true || device.ios == true) {
					if (document.getElementById('query_ajax_mobile') && document.getElementById('query-ajax-mobile-view')) {
						var getTpl = document.getElementById('query_ajax_mobile').innerHTML;
						var view = document.getElementById('query-ajax-mobile-view');
						laytpl(getTpl).render(res, function(html){
							view.innerHTML = html;
						});
						element.render('query-m-result');
					}
					$("#query-form").hide();
				} else {
					var html = "";
					if (list.length === 0) {
						html = '<tr><td colspan="6" style="text-align:center">无数据</td></tr>';
					} else {
						for (var j = 0; j < list.length; j++) {
							var orderstatus = converStatus(list[j]);
							html += '<tr><td><span class="orderid">' + escapeHtml(list[j].orderid) + '</span></td><td>' + escapeHtml(list[j].productname) + '</td><td>' + escapeHtml(list[j].number) + '</td><td>' + escapeHtml(list[j].money) + '</td><td>' + escapeHtml(createTime(list[j].addtime)) + '</td><td>' + orderstatus + '</td></tr>';
						}
					}
					$("#query-table tbody").html(html);
					$("#query-table").show();
				}
				layer.msg(res.msg, {icon: 1, time: 2000});
			} else {
				layer.msg(res.msg, {icon: 2, time: 5000});
			}
			refreshCaptcha();
		})
		.fail(function() {
			refreshCaptcha();
			layer.msg('服务器连接失败，请联系管理员', {icon: 2, time: 5000});
		})
		.always(function() {
			querying = false;
			layer.close(i);
		});
		return false;
	});

	exports('productquery', null);
});
