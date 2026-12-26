layui.define(['layer', 'table'], function(exports){
	var $ = layui.jquery;
	var layer = layui.layer;
	var table = layui.table;
	var device = layui.device();

	//分类id
	var tid = 0;
	if(typeof TID != "undefined"){
		tid = parseInt(TID, 10) || 0;
	}

	function buildCols(){
		if(device.weixin || device.android || device.ios){
			return [[
				{field: 'name', title: '商品名称', templet: '#name', minWidth: 120},
				{field: 'price', title: '单价', width: 80},
				{field: 'opt', title: '操作', width: 80, templet: '#opt', align: 'center', fixed: 'right'}
			]];
		}
		return [[
			{field: 'name', title: '商品名称', templet: '#name', minWidth: 120},
			{field: 'price', title: '单价', width: 80},
			{field: 'qty', title: '库存', width: 80, templet: '#qty', align: 'center'},
			{field: 'qty_sell', title: '销量', width: 80, align: 'center'},
			{field: 'auto', title: '发货模式', width: 100, templet: '#auto', align: 'center'},
			{field: 'opt', title: '操作', width: 120, templet: '#opt', align: 'center', fixed: 'right'}
		]];
	}

	function renderTable(where){
		table.render({
			elem: '#table',
			url: '/product/get',
			method: 'get',
			where: where,
			page: true,
			cellMinWidth: 60,
			cols: buildCols(),
			done: function(res){
				if(!res || Number(res.code) !== 0){
					layer.msg((res && res.msg) ? res.msg : '获取商品列表失败', {icon: 2, time: 5000});
				}
			}
		});
	}

	//密码分类
	if(typeof PASSWORD_GROUP != "undefined" && Number(PASSWORD_GROUP) > 0){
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
					$.ajax({
						url: '/product/get',
						type: 'GET',
						dataType: 'json',
						data: {'tid': tid, 'password': grouppassword, 'page': 1, 'limit': 10},
						success: function(res){
							if(res && Number(res.code) === 0){
								layer.close(groupLayerIndex);
								renderTable({'tid': tid});
							} else {
								layer.msg((res && res.msg) ? res.msg : '密码错误', {icon: 2, time: 5000});
							}
						},
						error: function(){
							layer.msg('服务器连接失败，请稍后重试', {icon: 2, time: 5000});
						}
					});
				}else{
					layer.msg("请输入密码", {icon: 2, time: 5000});
				}
			}
			,btn2: function(){
				location.href = '/product/';
			}
			,cancel: function(){
				location.href = '/product/';
			}
		});
	}else{
		renderTable({'tid': tid});
	}

	//首页广告弹窗（管理员配置的广告位保持原样）
	var layeradEl = $("#layerad");
	if (layeradEl.length) {
		var layerad = layeradEl.html();
		if(typeof(layerad) != "undefined" && layerad.length > 0){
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

	exports('product-list', null);
});
