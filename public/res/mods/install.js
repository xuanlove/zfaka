layui.define(['layer', 'form', 'code'], function (exports) {
	var $ = layui.jquery;
	var layer = layui.layer;
	var form = layui.form;

	layui.code();

	var len = $('.checkerror').length;
	if (len > 0) {
		$("#setpone").attr("href", "javascript:;");
		$("#setpone").attr("class", "layui-btn layui-btn-disabled");
	}

	form.verify({
		dbname: function (value) {
			var reg = /^[A-Za-z0-9_]{1,64}$/;
			if (!reg.test(value)) {
				return '数据库名只能包含英文字母、数字以及下划线（1-64位）';
			}
		},
		admindir: function (value) {
			var reg = /^[A-Z][a-zA-Z0-9]{4,15}$/;
			if (!reg.test(value)) {
				return '后台目录需以大写字母开头，后跟4-15位字母或数字';
			}
			var reserved = ['admin', 'index', 'member', 'product', 'crontab', 'install'];
			if (reserved.indexOf(value.toLowerCase()) !== -1) {
				return '后台目录不能使用系统保留模块名';
			}
		},
		adminpass2: function (value) {
			var pass = $('#adminpass').val();
			if (typeof pass !== 'string' || pass.length < 8 || pass.length > 72) {
				return '管理员登录密码长度须为 8-72 位';
			}
			if (value !== pass) {
				return '两次输入的管理员密码不一致';
			}
		}
	});

	//提交数据库
	form.on('submit(setptwo)', function (data) {
		if (typeof data.field.adminpass !== 'string' || data.field.adminpass.length < 8 || data.field.adminpass.length > 72) {
			layer.msg('管理员登录密码长度须为 8-72 位', { icon: 2, time: 5000 });
			return false;
		}
		if (data.field.adminpass !== data.field.adminpass2) {
			layer.msg('两次输入的管理员密码不一致', { icon: 2, time: 5000 });
			return false;
		}

		data.field.csrf_token = TOKEN;
		var i = layer.load(2, { shade: [0.5, '#fff'] });
		$.ajax({
			url: '/install/setptwo/ajax',
			type: 'POST',
			dataType: 'json',
			data: data.field,
		})
		.done(function (res) {
			if (res.code == '1') {
				layer.open({
					type: 1
					, offset: 'auto'
					, id: 'result'
					, closeBtn: 0
					, content: '<div style="padding: 20px 100px;">数据库安装成功</div>'
					, btn: '确定'
					, btnAlign: 'c'
					, shade: 0
					, yes: function () {
						location.href = '/install/last';
					}
				});
			} else {
				layer.msg(res.msg, { icon: 2, time: 5000 });
			}
		})
		.fail(function () {
			layer.msg('服务器连接失败，请联系管理员', { icon: 2, time: 5000 });
		})
		.always(function () {
			layer.close(i);
		});

		return false; //阻止表单跳转。
	});

	form.on('submit(upgrade_button)', function (data) {

		data.field.csrf_token = TOKEN;
		var i = layer.load(2, { shade: [0.5, '#fff'] });
		$.ajax({
			url: '/install/upgrade/ajax',
			type: 'POST',
			dataType: 'json',
			data: data.field,
		})
		.done(function (res) {
			if (res.code == '1') {
				layer.open({
					type: 1
					, offset: 'auto'
					, id: 'result'
					, content: '<div style="padding: 20px 100px;">更新成功</div>'
					, btn: '确定'
					, btnAlign: 'c'
					, shade: 0
					, yes: function () {
						location.href = '/' + ADMIN_DIR;
					}
				});
			} else {
				layer.msg(res.msg, { icon: 2, time: 5000 });
			}
		})
		.fail(function () {
			layer.msg('服务器连接失败，请联系管理员', { icon: 2, time: 5000 });
		})
		.always(function () {
			layer.close(i);
		});

		return false; //阻止表单跳转。
	});

	exports('install', null);
});
