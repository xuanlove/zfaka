layui.define(['layer', 'table', 'form'], function(exports){
	var $ = layui.jquery;
	var layer = layui.layer;
	var table = layui.table;
	var form = layui.form;

	function escapeHtml(str) {
		if (str === null || str === undefined) { return ''; }
		return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
	}

	form.on('submit(ticket)', function(data){

		data.field.csrf_token = TOKEN;
		var i = layer.load(2, {shade: [0.5, '#fff']});
		$.ajax({
			url: '/member/ticket/addajax',
			type: 'post',
			dataType: 'json',
			data: data.field
		})
		.done(function(res) {
			if (res && (res.code == '1' || res.code === 1)) {
				layer.msg(escapeHtml(res.msg || '提交成功'), {icon: 1, time: 1500}, function(){
					location.href = '/member/ticket/';
				});
			} else {
				layer.msg(escapeHtml((res && res.msg) || '提交失败'), {icon: 2, time: 5000});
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

	table.render({
		elem: '#ticketlist',
		url: '/member/ticket/ajax',
		page: true,
		cellMinWidth: 60,
		cols: [[
			{field: 'subject', title: '标题'},
			{field: 'addtime', title: '添加时间', width: 160, templet: '#addtime', align: 'center'},
			{title: '详情', width: 100, templet: '#details', align: 'center'}
		]]
	});

	exports('memberticket', null)
});
