layui.define(['layer', 'form', 'jquery', 'laytpl', 'element'], function(exports){
	var $ = layui.jquery;
	var layer = layui.layer;
	var form = layui.form;
	var device = layui.device();
	var laytpl = layui.laytpl;
	var element = layui.element;
	var lodding;

	function escapeHtml(str) {
		if (str === null || str === undefined) return '';
		return String(str).replace(/[&<>"']/g, function(c){
			return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];
		});
	}

	function createTime(v){
		var date = new Date();
		date.setTime(parseInt(v, 10)*1000);
		var y = date.getFullYear();
		var m = date.getMonth()+1;
		m = m<10?'0'+m:m;
		var d = date.getDate();
		d = d<10?("0"+d):d;
		var h = date.getHours();
		h = h<10?("0"+h):h;
		var M = date.getMinutes();
		M = M<10?("0"+M):M;
		var s = date.getSeconds();
		s = s<10?("0"+s):s;
		var str = y+"-"+m+"-"+d+" "+h+":"+M+":"+s;
		return str;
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
				str += ' <button class="view_kami layui-btn layui-btn-warm layui-btn-xs" data-orderid="'+escapeHtml(data.orderid)+'">提取卡密</button>';
				break;
			default:
				str = '<span class="layui-badge layui-bg-black">处理失败</span>';
				break;
		}
		return str;
	}

	$("#query-pane").on("click",".view_kami",function(event){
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
			}
		});
	});

	$('.loadcode').on('click', function(event) {
		event.preventDefault();
		$(this).attr('src', '/Captcha?t=productquery&n=' + Math.random());
	});

	form.on('submit(query)', function(data){
		data.field.csrf_token = TOKEN;
		var i = layer.load(2, {shade: [0.5, '#fff']});
		$.ajax({
			url: '/product/query/ajax/',
			type: 'POST',
			dataType: 'json',
			data: data.field,
		})
		.done(function(res) {
			if (res && res.code == '1') {
				$('.loadcode').attr('src', '/Captcha?t=productquery&n=' + Math.random());
				$('#L_vercode').val('');
				if (device.weixin == true || device.android == true || device.ios == true) {
					var getTpl = document.getElementById('query_ajax_mobile').innerHTML;
					var view = document.getElementById('query-ajax-mobile-view');
					var html = laytpl(getTpl).render(res);
					view.innerHTML = html;
					element.render('query-m-result');
					$("#query-form").hide();
				} else {
					$("#query-table tbody").html("");
					var html = "";
					var list = $.isArray(res.data) ? res.data : [];
					for (var i = 0, j = list.length; i < j; i++) {
						var orderstatus = converStatus(list[i]);
						html += '<tr><td><span class="orderid">'+escapeHtml(list[i].orderid)+'</span></td><td>'+escapeHtml(list[i].productname)+'</td><td>'+escapeHtml(list[i].number)+'</td><td>'+escapeHtml(list[i].money)+'</td><td>'+escapeHtml(createTime(list[i].addtime))+'</td><td>'+orderstatus+'</td></tr>';
					}
					$("#query-table tbody").prepend(html);
					$("#query-table").show();
				}
				layer.msg(String(res.msg || '查询成功'), {icon: 1, time: 2000});
			} else {
				$('.loadcode').attr('src', '/Captcha?t=productquery&n=' + Math.random());
				$('#L_vercode').val('');
				layer.msg(String(res && res.msg ? res.msg : '查询失败'), {icon: 2, time: 5000});
			}
		})
		.fail(function() {
			layer.msg('服务器连接失败，请联系管理员', {icon: 2, time: 5000});
		})
		.always(function() {
			layer.close(i);
		});
		return false;
	});

	exports('productquery', null);
});
