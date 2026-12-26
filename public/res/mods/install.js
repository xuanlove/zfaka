layui.define(['layer', 'form','code'], function(exports){
	var $ = layui.jquery;
	var layer = layui.layer;
	var form = layui.form;
	
	layui.code();
	
	var len = $('.checkerror').length;
	if(len>0){
		$("#setpone").attr("href","javascript:;");
		$("#setpone").attr("class","layui-btn layui-btn-disabled");
	}
	
	form.verify({
		dbname: function(value){
			var reg = /^[A-Za-z0-9_]+$/;
			if (!reg.test(value) || value.length < 1 || value.length > 64) {
				return '数据库名只能包含英文字母、数字以及下划线（1-64位）';
			}
		},
		admindir: function(value){
			var reg = /^[A-Z][a-zA-Z0-9]{4,15}$/;
			var lower = value.toLowerCase();
			var reserved = ['admin', 'index', 'member', 'product', 'crontab', 'install'];
			if (!reg.test(value)) {
				return '后台目录须以大写字母开头，后接4-15位字母或数字';
			}
			if (reserved.indexOf(lower) !== -1) {
				return '后台目录不能使用系统保留模块名';
			}
		},
		adminpass: function(value){
			if (value.length < 8 || value.length > 72) {
				return '管理员登录密码长度须为 8-72 位';
			}
		},
		adminpass2: function(value){
			if (value !== $('#adminpass').val()) {
				return '两次输入的管理员密码不一致';
			}
		}
	});
	//提交数据库
	form.on('submit(setptwo)', function(data){

		data.field.csrf_token = (typeof TOKEN !== 'undefined' && TOKEN) ? TOKEN : (data.field.csrf_token || '');
		var i = layer.load(2,{shade: [0.5,'#fff']});
		$.ajax({
			url: '/install/setptwo/ajax',
			type: 'POST',
			dataType: 'json',
			data: data.field
		})
		.done(function(res) {
			if (res.code == '1') {
				layer.open({
					type: 1
					,offset: 'auto'
					,id: 'result'
					,content: '<div style="padding: 20px 100px;">数据库安装成功</div>'
					,btn: '确定'
					,btnAlign: 'c'
					,shade: 0
					,yes: function(){
						location.href = '/install/last';
					}
				});
			} else {
				layer.msg(res.msg,{icon:2,time:5000});
			}
		})
		.fail(function() {
			layer.msg('服务器连接失败，请联系管理员',{icon:2,time:5000});
		})
		.always(function() {
			layer.close(i);
		});

		return false; //阻止表单跳转。
	});

	form.on('submit(upgrade_button)', function(data){

		data.field.csrf_token = (typeof TOKEN !== 'undefined' && TOKEN) ? TOKEN : (data.field.csrf_token || '');
		var i = layer.load(2,{shade: [0.5,'#fff']});
		$.ajax({
			url: '/install/upgrade/ajax',
			type: 'POST',
			dataType: 'json',
			data: data.field
		})
		.done(function(res) {
			if (res.code == '1') {
				layer.open({
					type: 1
					,offset: 'auto'
					,id: 'result'
					,content: '<div style="padding: 20px 100px;">更新成功</div>'
					,btn: '确定'
					,btnAlign: 'c'
					,shade: 0
					,yes: function(){
						var targetDir = (res && res.admindir) ? res.admindir : ((typeof ADMIN_DIR !== 'undefined' && ADMIN_DIR) ? ADMIN_DIR : '');
						location.href = targetDir ? ('/' + targetDir) : '/';
					}
				});
			} else {
				layer.msg(res.msg,{icon:2,time:5000});
			}
		})
		.fail(function() {
			layer.msg('服务器连接失败，请联系管理员',{icon:2,time:5000});
		})
		.always(function() {
			layer.close(i);
		});

		return false; //阻止表单跳转。
	});
	
	exports('install',null)
});
