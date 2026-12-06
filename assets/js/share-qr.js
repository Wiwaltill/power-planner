document.querySelectorAll('img[data-share-qr]').forEach(image => {
  const code = qrcode(0, 'M');
  code.addData(image.dataset.shareQr);
  code.make();
  image.src = code.createDataURL(6);
});
