layui.define(['layer', 'form'], function(exports){
	var $ = layui.jquery;
	var layer = layui.layer;
	var form = layui.form;


	// 下载ZIP包
    function download() {
		var i = layer.load(2,{shade: [0.5,'#fff']});
        $.ajax({
            type: "POST",
            dataType: "json",
            url: '/'+ADMIN_DIR+'/upgrade/getremotefile',
            timeout: 180000, //升级包下载可能较慢，允许3分钟超时
            data: {"csrf_token": TOKEN,'method':"download"}, //post数据
            success: function (res, textStatus) {
				if (res.code == '1' || res.code == 1) {
					layer.msg('升级包下载并更新文件成功，即将跳转数据库升级页',{icon:1,time:2000});
					setTimeout(function(){
						location.href = '/install/upgrade';
					}, 1500);
				}else{
					layer.msg(res.msg,{icon:2,time:5000});
				}
            },
			error: function(XMLHttpRequest){
				if (XMLHttpRequest.statusText === 'timeout') {
					layer.msg('升级请求超时，请稍候确认服务器文件状态或手动升级',{icon:2,time:6000});
				} else {
					layer.msg('升级请求失败，请稍后重试',{icon:2,time:5000});
				}
			},
			complete: function(){
				layer.close(i);
			}
        });
    }

	form.on('submit(download)', function(data){
		download();
		return false;
	});
	exports('adminupgrade',null)
});
