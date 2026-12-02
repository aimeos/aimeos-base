<?php

namespace Aimeos\Base\Process;


class PcntlTest extends \PHPUnit\Framework\TestCase
{
	protected function setUp() : void
	{
		if( function_exists( 'pcntl_fork' ) === false ) {
			$this->markTestSkipped( 'PCNTL extension not available' );
		}
	}


	public function testClone()
	{
		$object = new \Aimeos\Base\Process\Pcntl();
		$this->assertNotSame( $object, clone $object );
	}


	public function testExec()
	{
		$fcn = function() {};
		$this->assertEquals( 0, $this->access( 'exec' )->invokeArgs( new \Aimeos\Base\Process\Pcntl(), [$fcn, []] ) );
	}


	public function testExecException()
	{
		$this->expectException( \Exception::class );

		$fcn = function() { throw new \Exception(); };
		$this->access( 'exec' )->invokeArgs( new \Aimeos\Base\Process\Pcntl(), [$fcn, []] );
	}


	public function testIsAvailable()
	{
		$object = new \Aimeos\Base\Process\Pcntl();
		$this->assertTrue( $object->isAvailable() );
	}


	public function testRun()
	{
		$object = new \Aimeos\Base\Process\Pcntl( 1 );
		$fcn = function() { sleep( 1 ); };

		$start = microtime( true );
		$return = $object->start( $fcn, [\TestHelper::getConfig()] )->start( $fcn, [] )->wait();
		$msec = ( microtime( true ) - $start );

		$this->assertInstanceOf( \Aimeos\Base\Process\Iface::class, $return );
		$this->assertGreaterThan( 1, $msec );
	}


	public function testWaitError()
	{
		$object = new \Aimeos\Base\Process\Pcntl();
		$fcn = function() { exit( 1 ); };

		$this->expectException( \Aimeos\Base\Process\Exception::class );
		$this->expectExceptionMessageMatches( '/exited with status 1/' );

		$this->silent( fn() => $object->start( $fcn, [] )->wait() );
	}


	public function testWaitErrorRestart()
	{
		$file = tempnam( sys_get_temp_dir(), 'pcntl' );
		$object = new \Aimeos\Base\Process\Pcntl();
		$fcn = function() use ( $file ) { file_put_contents( $file, 'x', FILE_APPEND ); exit( 1 ); };

		try
		{
			$this->silent( fn() => $object->start( $fcn, [], true )->wait() );
			$this->fail( 'Exception expected' );
		}
		catch( \Aimeos\Base\Process\Exception $e )
		{
			$this->assertEquals( 'xx', file_get_contents( $file ) );
		}
		finally
		{
			unlink( $file );
		}
	}


	public function testWaitSignal()
	{
		$object = new \Aimeos\Base\Process\Pcntl();
		$fcn = function() { posix_kill( posix_getpid(), SIGKILL ); };

		$this->expectException( \Aimeos\Base\Process\Exception::class );
		$this->expectExceptionMessageMatches( '/terminated by signal 9/' );

		$this->silent( fn() => $object->start( $fcn, [] )->wait() );
	}


	public function testSigterm()
	{
		$object = new \Aimeos\Base\Process\Pcntl();
		$fcn = function() { posix_kill( posix_getpid(), SIGTERM ); pcntl_signal_dispatch(); };

		$this->expectException( \Aimeos\Base\Process\Exception::class );
		$this->expectExceptionMessageMatches( '/exited with status 143/' );

		$this->silent( fn() => $object->start( $fcn, [] )->wait() );
	}


	public function testWaitWaitsForAll()
	{
		$file = tempnam( sys_get_temp_dir(), 'pcntl' );
		$object = new \Aimeos\Base\Process\Pcntl( 2 );

		try
		{
			$this->silent( fn() => $object->start( function() { exit( 1 ); }, [] )
				->start( function() use ( $file ) { usleep( 200000 ); file_put_contents( $file, 'done' ); }, [] )
				->wait() );
			$this->fail( 'Exception expected' );
		}
		catch( \Aimeos\Base\Process\Exception $e )
		{
			$this->assertEquals( 'done', file_get_contents( $file ) );
		}
		finally
		{
			unlink( $file );
		}
	}


	protected function silent( \Closure $fcn )
	{
		$log = ini_set( 'error_log', '/dev/null' );

		try {
			return $fcn();
		} finally {
			ini_set( 'error_log', $log );
		}
	}


	protected function access( $name )
	{
		$class = new \ReflectionClass( \Aimeos\Base\Process\Pcntl::class );
		$method = $class->getMethod( $name );
		$method->setAccessible( true );

		return $method;
	}
}



class DiscardFilter extends \php_user_filter
{
	public function filter( $in, $out, &$consumed, $closing ) : int
	{
		while( $bucket = stream_bucket_make_writeable( $in ) )
		{
			$bucket->data = '';
			$consumed += $bucket->datalen;
			stream_bucket_append( $out, $bucket );
		}
		return PSFS_PASS_ON;
	}
}
