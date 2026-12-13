window.logicalFormsSettingControls.register('qa_settings', {
 read(control) {
  return control.dataset.valueType === 'object' ? JSON.parse(control.value) : control.value;
 },
 mount(control) { control.dataset.qaMounted = 'true'; }
});
