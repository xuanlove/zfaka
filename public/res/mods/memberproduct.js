layui.define(['layer', 'table'], function(exports){
	var $ = layui.jquery;
	var layer = layui.layer;
	var table = layui.table;

	function escapeHtml(value) {
		return String(value == null ? '' : value)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;')
			.replace(/'/g, '&#39;');
	}

	table.render({
		elem: '#order',
		url: '/member/product/ajax',
		page: true,
		cellMinWidth:60,
		cols: [[
			{field: 'id', title: 'ID', width:80},
			{field: 'productname', title: '订单名称',minWidth:200},
			{field: 'price', title: '单价',width:80},
			{field: 'number', title: '数量',width:80},
			{field: 'money', title: '金额',width:80},
			{field: 'addtime', title: '下单时间', width:150, templet: '#addtime',align:'center'},
			{field: 'status', title: '状态', width:80, align:'center', templet: function(d){
				var status = parseInt(d.status, 10);
				if (status === 0) {
					return '<span class="layui-badge layui-bg-gray">待付款</span>';
				}
				if (status === 1) {
					return '<span class="layui-badge layui-bg-blue">待处理</span>';
				}
				if (status === 2) {
					return '<span class="layui-badge layui-bg-green">已完成</span>';
				}
				return '<span class="layui-badge layui-bg-black">处理失败</span>';
			}},
			{title: '操作', width:120, templet: function(d){
				var id = parseInt(d.id, 10) || 0;
				var queryUrl = '/product/query/?zlkbmethod=auto&orderid=' + encodeURIComponent(d.orderid == null ? '' : String(d.orderid));
				return '<a href="' + escapeHtml(queryUrl) + '" class="layui-btn layui-btn-warm layui-btn-xs">查看</a> ' +
					'<a href="javascript:;" class="layui-btn layui-btn-xs layui-btn-danger" lay-event="del" data-id="' + id + '">删除</a>';
			}}
		]]
	});

	table.on('tool(table)', function(obj){
		if (obj.event !== 'del') {
			return;
		}
		var id = parseInt(obj.data.id, 10) || 0;
		if (id <= 0) {
			layer.msg('参数错误', {icon: 2});
			return;
		}
		layer.confirm('确定删除该订单记录吗？', function(index){
			layer.close(index);
			var loading = layer.load(2, {shade: [0.3, '#fff']});
			$.ajax({
				url: '/member/product/delete/',
				type: 'POST',
				dataType: 'json',
				data: {id: id, csrf_token: TOKEN}
			}).done(function(res) {
				if (String(res.code) === '1') {
					layer.msg(escapeHtml(res.msg || '删除成功'), {icon: 1});
					obj.del();
				} else {
					layer.msg(escapeHtml(res.msg || '删除失败'), {icon: 2});
				}
			}).fail(function() {
				layer.msg('服务器连接失败，请稍后再试', {icon: 2});
			}).always(function() {
				layer.close(loading);
			});
		});
	});

	exports('memberproduct',null)
});
