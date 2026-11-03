const fs = require('node:fs');
const path = require('node:path');
const {chromium} = require(process.env.PLAYWRIGHT_MODULE || 'playwright');
const root=path.resolve(__dirname,'../..');
const out=path.join(root,'artifacts/settings-demo');
(async()=>{
	const browser=await chromium.launch({headless:true,executablePath:process.env.CHROME_EXECUTABLE});
	const checks=[];let failure=null;
	const assert=(condition,label)=>{if(!condition)throw new Error(label);checks.push(label);};
	try{
		const context=await browser.newContext({ignoreHTTPSErrors:true,viewport:{width:1440,height:1100}});
		await context.addCookies(JSON.parse(fs.readFileSync(path.join(root,'.cache/browser-session.json'),'utf8')).cookies);
		const page=await context.newPage();
		await page.goto('http://gmwdev.local/wp-admin/admin.php?page=logical-forms-settings-demo&lforms_tab=controls',{waitUntil:'networkidle'});
		await page.locator('.lforms-select').waitFor();
		await page.getByLabel('Example amount',{exact:true}).focus();
		await page.keyboard.press('Tab');
		assert(await page.getByLabel('Example date',{exact:true}).evaluate(input=>input===document.activeElement),'Keyboard Tab follows native control order');
		assert(await page.getByLabel('Example date',{exact:true}).evaluate(input=>getComputedStyle(input).outlineColor)==='rgb(203, 72, 39)','Keyboard focus uses the shared visible accent');
		const search=page.locator('.lforms-select .ts-control input');
		await search.focus();await search.fill('Design');
		await page.locator('.lforms-select .ts-dropdown .option[data-value="design"]').waitFor({state:'visible'});
		await page.locator('.lforms-select .ts-dropdown .option[data-value="development"]').waitFor({state:'hidden'});
		await search.press('ArrowDown');await search.press('Enter');
		assert(await page.locator('[name="settings[categories][]"]').evaluate(select=>Array.from(select.selectedOptions).some(option=>option.value==='design')),'Keyboard search and Enter select an available option');
		await search.fill('');await search.press('Backspace');
		assert(!(await page.locator('[name="settings[categories][]"]').evaluate(select=>Array.from(select.selectedOptions).some(option=>option.value==='design'))),'Keyboard Backspace removes the selected item');
		await page.setViewportSize({width:390,height:844});
		assert(await page.locator('[data-settings-owner="lforms-main"][data-settings-prefix]').evaluate(element=>element.scrollWidth<=element.clientWidth+1),'Number/date/enhanced controls fit the mobile viewport');
		await page.screenshot({path:path.join(out,'controls-mobile.png'),fullPage:true});
		await page.goto('http://gmwdev.local/wp-admin/admin.php?page=logical-forms-isolation',{waitUntil:'networkidle'});
		await page.locator('.alpha-select').waitFor();
		const alpha=page.locator('[data-settings-owner="alpha-demo"][data-settings-prefix]');
		const beta=page.locator('[data-settings-owner="beta-demo"][data-settings-prefix]');
		const buttonColor=await beta.getByRole('button',{name:'Reset this panel'}).evaluate(button=>getComputedStyle(button).color);
		assert(buttonColor==='rgb(37, 39, 35)','Secondary buttons retain the shared charcoal theme');
		assert(await page.locator('[data-settings-owner="lforms-main"][data-settings-prefix]').evaluate(element=>element.scrollWidth<=element.clientWidth+1),'Nested prefixed panels fit the mobile viewport');
		await page.screenshot({path:path.join(out,'isolation-mobile.png'),fullPage:true});
		await page.setViewportSize({width:1440,height:1100});
		await page.locator('h1').click();
		await page.screenshot({path:path.join(out,'isolation-desktop.png'),fullPage:true});
		await alpha.getByLabel('Example email',{exact:true}).click();await alpha.getByLabel('Example email',{exact:true}).fill('alpha.changed@example.test');
		await beta.getByLabel('Example email',{exact:true}).click();await beta.getByLabel('Example email',{exact:true}).fill('beta.changed@example.test');
		let prompts=0;
		page.on('dialog',async dialog=>{if(dialog.type()==='beforeunload')prompts++;await dialog.accept();});
		await page.goto('http://gmwdev.local/wp-admin/admin.php?page=logical-forms',{waitUntil:'networkidle'});
		assert(prompts===1,'Two dirty instances produce one native navigation prompt');
		await page.goto('http://gmwdev.local/wp-admin/admin.php?page=logical-forms-settings-demo',{waitUntil:'networkidle'});
		await page.locator('h1').click();
		await page.screenshot({path:path.join(out,'general-desktop.png'),fullPage:true});
	}catch(error){failure=error.message;process.exitCode=1;}
	finally{
		fs.writeFileSync(path.join(out,'browser-extra.json'),JSON.stringify({passed:checks.length,checks,failure},null,2)+'\n');
		console.log(JSON.stringify({passed:checks.length,failure},null,2));
		await browser.close();
	}
})();
