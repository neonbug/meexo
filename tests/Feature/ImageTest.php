<?php namespace Tests\Feature;

use Tests\TestCase;

class ImageTest extends TestCase {

	protected function setUp(): void
	{
		parent::setUp();
		if (!is_dir('uploads/news')) mkdir('uploads/news', 0777, true);
		copy($this->createImage(), 'uploads/news/photo.jpg');
	}

	public function testUrls()
	{
		$this->assertSame('/uploads/news/photo-150x100.jpg', \CroppaExt::url('uploads/news/photo.jpg', 150, 100));
		$this->assertSame('/uploads/news/photo-290x_-resize.jpg', \CroppaExt::url_resize('uploads/news/photo.jpg', 290));
		$this->assertSame('uploads/news/photo.gif', \CroppaExt::url('uploads/news/photo.gif', 150, 100));

		$this->assertStringContainsString('src="/uploads/images/a-500x_-resize.jpg"',
			resize_contents_images('<img src="/uploads/images/a.jpg">', 500));
	}

	public function testCropsAreCreatedOnRequest()
	{
		$this->assertImageSize(150, 100, '/uploads/news/photo-150x100.jpg');
		$this->assertImageSize(300, 200, '/uploads/news/photo-300x_-resize.jpg');
		$this->get('/uploads/news/missing-150x100.jpg')->assertStatus(404);
	}

	private function assertImageSize($width, $height, $url)
	{
		$response = $this->get($url);
		$response->assertStatus(200);
		$this->assertSame('image/jpeg', $response->headers->get('Content-Type'));

		$size = getimagesize(ltrim($url, '/'));
		$this->assertSame([ $width, $height ], [ $size[0], $size[1] ]);
	}

}
